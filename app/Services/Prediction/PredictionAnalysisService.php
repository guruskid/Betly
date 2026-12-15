<?php

namespace App\Services\Prediction;

use App\Enums\FixtureStatus;
use App\Jobs\GeneratePredictionAnalysisJob;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionAnalysis;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;
use UnexpectedValueException;

/**
 * Coordinates the optional Qwen3 review layer.
 *
 * The LLM never calculates a probability. This service assembles an evidence
 * pack from stored model output, sends it through the FastAPI engine and
 * validates the prose before it is persisted. Any failure leaves the
 * mathematical predictions untouched.
 */
class PredictionAnalysisService
{
    public function __construct(
        private readonly PredictionEngineClient $client,
        private readonly FixtureFeatureBuilder $features,
    ) {}

    public function enabled(): bool
    {
        return (bool) config('betly.analysis.enabled', true) && $this->client->isEnabled();
    }

    public function forFixture(Fixture|int $fixture): ?PredictionAnalysis
    {
        $fixtureId = $fixture instanceof Fixture ? $fixture->id : $fixture;

        $analysis = PredictionAnalysis::query()
            ->where('fixture_id', $fixtureId)
            ->completed()
            ->first();

        if ($analysis === null || ! $analysis->isCompleted()) {
            return null;
        }

        // A review describes the probabilities it was given. Predictions are
        // refreshed every couple of hours; only hide the review when the model
        // output actually changed, not merely because the row was rewritten.
        $latestPrediction = Prediction::query()->where('fixture_id', $fixtureId)->max('generated_at');

        if ($latestPrediction !== null
            && $analysis->completed_at !== null
            && $analysis->completed_at->lt(Carbon::parse($latestPrediction))) {
            $model = $fixture instanceof Fixture ? $fixture : Fixture::query()->find($fixtureId);

            if ($model !== null && $this->inputHashForFixture($model) === $analysis->input_hash) {
                $analysis->forceFill(['completed_at' => now()])->save();

                return $analysis;
            }

            return null;
        }

        return $analysis;
    }

    /**
     * Hash of the model inputs for a fixture, or null when it has no active
     * predictions to review.
     */
    private function inputHashForFixture(Fixture $fixture): ?string
    {
        $fixture->loadMissing(['league', 'homeTeam', 'awayTeam']);

        $predictions = $fixture->predictions()
            ->with('market')
            ->get()
            ->filter(fn (Prediction $prediction): bool => $prediction->market?->is_active === true)
            ->values();

        if ($predictions->isEmpty()) {
            return null;
        }

        return $this->inputHash($this->payloadFor($fixture, $predictions));
    }

    /**
     * Queue a review without blocking the caller. Repeated calls are collapsed
     * by a short-lived cache lock plus the job's own unique id.
     */
    public function request(Fixture $fixture, bool $force = false, bool $priority = false): bool
    {
        if (! $this->enabled() || ! $fixture->isPredictionOpen() || $fixture->isSample()) {
            return false;
        }

        // Never spend an LLM call on a league-average guess. The generation
        // pipeline also checks this, but the mobile/admin paths can request a
        // fixture directly. Only active markets are analysed, so only their
        // quality counts.
        $quality = $fixture->predictions()
            ->whereHas('market', fn ($query) => $query->where('is_active', true))
            ->max('data_quality');

        if ($quality === null || (float) $quality < (float) config('betly.analysis.minimum_data_quality', 0.35)) {
            return false;
        }

        $existing = PredictionAnalysis::query()->where('fixture_id', $fixture->id)->first();

        if (! $force && $existing?->isCompleted()) {
            try {
                $currentHash = $this->inputHashForFixture($fixture);

                // Identical inputs mean the stored prose is still accurate.
                // Touch the timestamp so it no longer looks older than the
                // freshly rewritten prediction rows, and skip the LLM call.
                if ($currentHash !== null && $existing->input_hash === $currentHash) {
                    $latestPrediction = Prediction::query()->where('fixture_id', $fixture->id)->max('generated_at');

                    if ($latestPrediction !== null
                        && $existing->completed_at !== null
                        && $existing->completed_at->lt(Carbon::parse($latestPrediction))) {
                        $existing->update(['completed_at' => now()]);
                    }

                    return false;
                }
            } catch (Throwable $exception) {
                Log::warning('Unable to verify stored analysis input', [
                    'fixture_id' => $fixture->id,
                    'error' => Str::limit($exception->getMessage(), 200),
                ]);

                return false;
            }
        }

        if (! $force && $existing?->status === PredictionAnalysis::STATUS_PENDING
            && $existing->updated_at?->gt(now()->subHours(6))) {
            return false;
        }

        $lock = 'prediction-analysis:queued:'.$fixture->id;

        if (! $force && ! Cache::add($lock, true, now()->addMinutes(15))) {
            return false;
        }

        PredictionAnalysis::updateOrCreate(
            ['fixture_id' => $fixture->id],
            [
                'status' => PredictionAnalysis::STATUS_PENDING,
                'requested_at' => now(),
            ],
        );

        $queue = $priority ? 'ai-priority' : (string) config('betly.analysis.queue', 'ai');

        GeneratePredictionAnalysisJob::dispatch($fixture->id)
            ->onQueue($queue);

        return true;
    }

    /**
     * Queue reviews for the next fixtures that already have model output.
     */
    public function requestMany(int $limit = 10, bool $force = false): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        $fixtures = $this->candidateFixtures($limit, $force);

        $queued = 0;

        foreach ($fixtures as $fixture) {
            $queued += $this->request($fixture, $force) ? 1 : 0;
        }

        return $queued;
    }

    /**
     * Fixtures that need a review: never analysed, whose predictions changed
     * since the stored review, or whose previous attempt failed/stalled.
     *
     * @return Collection<int, Fixture>
     */
    public function candidateFixtures(int $limit, bool $force = false): Collection
    {
        $limit = max(1, min(50, $limit));
        $minimumQuality = (float) config('betly.analysis.minimum_data_quality', 0.35);
        $pendingCutoff = now()->subHours(6);
        $failedCutoff = now()->subMinutes(30);

        $latestPredictions = Prediction::query()
            ->select('fixture_id', DB::raw('MAX(generated_at) as latest_generated_at'))
            ->groupBy('fixture_id');

        return Fixture::query()
            ->select('fixtures.*')
            ->where('fixtures.status', FixtureStatus::Scheduled->value)
            ->where('fixtures.kickoff_at', '>', now())
            ->where('fixtures.is_demo', false)
            ->whereHas('predictions', fn ($query) => $query
                ->where('is_recommended', true)
                ->where('data_quality', '>=', $minimumQuality))
            ->leftJoin('prediction_analyses as pa', 'pa.fixture_id', '=', 'fixtures.id')
            ->leftJoinSub($latestPredictions, 'lp', 'lp.fixture_id', '=', 'fixtures.id')
            ->when(! $force, fn ($query) => $query->where(function ($outer) use ($pendingCutoff, $failedCutoff): void {
                $outer->whereNull('pa.id')
                    ->orWhere(function ($stale): void {
                        $stale->where('pa.status', PredictionAnalysis::STATUS_COMPLETED)
                            ->where(function ($newer): void {
                                $newer->whereNull('lp.latest_generated_at')
                                    ->orWhereColumn('pa.completed_at', '<', 'lp.latest_generated_at');
                            });
                    })
                    ->orWhere(function ($failed) use ($failedCutoff): void {
                        $failed->where('pa.status', PredictionAnalysis::STATUS_FAILED)
                            ->where('pa.updated_at', '<', $failedCutoff);
                    })
                    ->orWhere(function ($pending) use ($pendingCutoff): void {
                        $pending->where('pa.status', PredictionAnalysis::STATUS_PENDING)
                            ->where('pa.updated_at', '<', $pendingCutoff);
                    });
            }))
            // Closest kick-off first: a review published after the match has
            // started is worthless. League priority only breaks ties.
            ->orderBy('fixtures.kickoff_at')
            ->orderByRaw('COALESCE((select priority from leagues where leagues.id = fixtures.league_id), 99) asc')
            ->limit($limit)
            ->get();
    }

    /**
     * Whether a review is currently waiting in the queue for this fixture.
     */
    public function isPending(Fixture|int $fixture): bool
    {
        $fixtureId = $fixture instanceof Fixture ? $fixture->id : $fixture;

        return PredictionAnalysis::query()
            ->where('fixture_id', $fixtureId)
            ->where('status', PredictionAnalysis::STATUS_PENDING)
            ->exists();
    }

    /**
     * Synchronous worker path used by the queued job and the backfill command.
     */
    public function analyse(Fixture $fixture, bool $force = false): ?PredictionAnalysis
    {
        if (! $this->enabled()) {
            $existing = PredictionAnalysis::query()->where('fixture_id', $fixture->id)->first();

            // Never replace a stored review with a "disabled" marker; turning
            // the layer off must leave completed analyses readable.
            if (! $existing?->isCompleted()) {
                PredictionAnalysis::updateOrCreate(
                    ['fixture_id' => $fixture->id],
                    [
                        'status' => PredictionAnalysis::STATUS_DISABLED,
                        'error' => null,
                        'requested_at' => now(),
                    ],
                );
            }

            Cache::forget('prediction-analysis:queued:'.$fixture->id);

            return null;
        }

        $fixture->loadMissing(['league', 'homeTeam', 'awayTeam', 'predictions.market']);

        $predictions = $fixture->predictions
            ->filter(fn (Prediction $prediction): bool => $prediction->market?->is_active === true)
            ->values();

        $existing = PredictionAnalysis::query()->where('fixture_id', $fixture->id)->first();

        if ($predictions->isEmpty()) {
            return $this->recordSkipped($fixture, $existing, 'Skipped: no active market predictions.');
        }

        $payload = $this->payloadFor($fixture, $predictions);
        $hash = $this->inputHash($payload);

        if (! $force && $existing?->isCompleted() && $existing->input_hash === $hash) {
            // Same inputs as the stored review. If predictions were regenerated
            // with identical output, refresh the timestamp so the review is not
            // hidden as stale.
            $latest = Prediction::query()->where('fixture_id', $fixture->id)->max('generated_at');

            if ($latest !== null
                && $existing->completed_at !== null
                && $existing->completed_at->lt(Carbon::parse($latest))) {
                $existing->update(['completed_at' => now()]);
            }

            return $existing;
        }

        if (! $force && (float) ($payload['prediction']['data_quality'] ?? 0) < (float) config('betly.analysis.minimum_data_quality', 0.35)) {
            return $this->recordSkipped($fixture, $existing, 'Skipped: data quality is below the analysis floor.');
        }

        $started = microtime(true);

        try {
            $response = $this->client->analyse($payload);
            $validated = $this->validateResponse($response, $fixture, $payload);
        } catch (Throwable $exception) {
            Log::warning('AI analysis failed', [
                'fixture_id' => $fixture->id,
                'error' => Str::limit($exception->getMessage(), 300),
            ]);

            return $this->recordFailure($fixture, $existing, $this->safeError($exception));
        }

        $duration = (int) round((microtime(true) - $started) * 1000);
        $analysis = $validated['analysis'];

        Cache::forget('prediction-analysis:queued:'.$fixture->id);

        return PredictionAnalysis::updateOrCreate(
            ['fixture_id' => $fixture->id],
            [
                'status' => PredictionAnalysis::STATUS_COMPLETED,
                'source' => $validated['source'],
                'model_name' => $validated['model'],
                'model_version' => (string) ($payload['prediction']['model_version'] ?? ''),
                'input_hash' => $hash,
                'data_quality' => $validated['data_quality'],
                'recommended_review' => (bool) ($analysis['recommended_review'] ?? false),
                'summary' => Str::limit((string) ($analysis['summary'] ?? ''), 1000),
                'payload' => [
                    'analysis' => $analysis,
                    'evidence' => $validated['evidence'],
                    'llm' => $validated['llm'],
                ],
                'duration_ms' => $duration,
                'error' => null,
                'requested_at' => $existing?->requested_at ?? now(),
                'completed_at' => now(),
            ],
        );
    }

    /**
     * @param  Collection<int, Prediction>  $predictions
     * @return array<string, mixed>
     */
    public function payloadFor(Fixture $fixture, $predictions = null): array
    {
        $predictions ??= $fixture->predictions()
            ->with('market')
            ->get()
            ->filter(fn (Prediction $prediction): bool => $prediction->market?->is_active === true)
            ->values();

        $markets = $predictions
            ->groupBy('prediction_market_id')
            ->map(function ($group): ?array {
                $first = $group->first();
                $market = $first?->market;

                if (! $market) {
                    return null;
                }

                return [
                    'code' => (string) $market->code,
                    'name' => (string) $market->name,
                    'outcomes' => $group
                        ->sortByDesc(fn (Prediction $prediction): float => (float) $prediction->probability)
                        ->map(fn (Prediction $prediction): array => [
                            'code' => (string) $prediction->outcome_code,
                            'label' => (string) $prediction->outcome_label,
                            'probability' => round((float) $prediction->probability, 2),
                        ])
                        ->values()
                        ->all(),
                ];
            })
            ->filter()
            ->values()
            ->all();

        $dataQuality = $predictions->max(fn (Prediction $prediction): float => (float) ($prediction->data_quality ?? 0));
        $first = $predictions->first();

        return [
            'features' => $this->features->build($fixture),
            'prediction' => [
                'model_version' => (string) ($first?->model_version ?? 'unknown'),
                'experimental' => (bool) ($first?->is_experimental ?? true),
                'data_quality' => is_numeric($dataQuality) ? round((float) $dataQuality, 3) : null,
                // PHP encodes [] as a JSON array; the engine expects an object.
                'expected_goals' => (object) [],
                'markets' => $markets,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function inputHash(array $payload): string
    {
        return hash('sha256', json_encode([
            'features' => $payload['features'] ?? [],
            'prediction' => $payload['prediction'] ?? [],
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Strictly validate the engine response. Fixture ids, probabilities and
     * market names come from Betly data; only prose is taken from the model.
     *
     * @param  array<string, mixed>  $response
     * @param  array<string, mixed>  $payload
     * @return array{analysis: array<string, mixed>, source: string, model: ?string, data_quality: string, evidence: array<string, mixed>, llm: array<string, mixed>}
     */
    private function validateResponse(array $response, Fixture $fixture, array $payload): array
    {
        $analysis = $response['analysis'] ?? null;

        if (! is_array($analysis)) {
            throw new UnexpectedValueException('Analysis response did not contain an analysis object.');
        }

        $source = $response['source'] ?? null;

        if (! in_array($source, ['qwen', 'deterministic'], true)) {
            throw new UnexpectedValueException('Analysis response contained an invalid source.');
        }

        $marketNames = collect($payload['prediction']['markets'] ?? [])
            ->mapWithKeys(fn (array $market): array => [(string) $market['code'] => (string) $market['name']])
            ->all();

        $marketNotes = [];

        foreach ((array) ($analysis['market_analysis'] ?? []) as $note) {
            if (! is_array($note)) {
                continue;
            }

            $code = (string) ($note['market_code'] ?? '');

            if ($code === '' || ! isset($marketNames[$code])) {
                continue;
            }

            $assessment = $this->cleanText($note['assessment'] ?? '', 900);

            if ($assessment === '') {
                continue;
            }

            $marketNotes[] = [
                'market_code' => $code,
                'market_name' => $marketNames[$code],
                'assessment' => $assessment,
                'confidence_note' => $this->cleanText($note['confidence_note'] ?? '', 260),
            ];

            if (count($marketNotes) >= 8) {
                break;
            }
        }

        $summary = $this->cleanText($analysis['summary'] ?? '', 1200);
        $teamAnalysis = is_array($analysis['team_analysis'] ?? null) ? $analysis['team_analysis'] : [];
        $homeText = $this->cleanText($teamAnalysis['home'] ?? '', 900);
        $awayText = $this->cleanText($teamAnalysis['away'] ?? '', 900);

        if ($summary === '' && $homeText === '' && $awayText === '' && $marketNotes === []) {
            throw new UnexpectedValueException('Analysis response was empty.');
        }

        $quality = is_array($analysis['data_quality'] ?? null) ? $analysis['data_quality'] : [];
        $qualityStatus = (string) ($quality['status'] ?? 'limited');

        if (! in_array($qualityStatus, ['good', 'limited', 'poor'], true)) {
            $qualityStatus = 'limited';
        }

        $evidence = is_array($response['evidence'] ?? null) ? $response['evidence'] : [];
        $llm = is_array($response['llm'] ?? null) ? $response['llm'] : [];

        return [
            'analysis' => [
                'fixture_id' => $fixture->id,
                'summary' => $summary,
                'team_analysis' => ['home' => $homeText, 'away' => $awayText],
                'market_analysis' => $marketNotes,
                'model_agreement' => $this->cleanText($analysis['model_agreement'] ?? '', 900),
                'model_disagreement' => $this->cleanList($analysis['model_disagreement'] ?? []),
                'data_quality' => [
                    'status' => $qualityStatus,
                    'missing_information' => $this->cleanList($quality['missing_information'] ?? [], 12),
                ],
                'risks' => $this->cleanList($analysis['risks'] ?? []),
                'recommended_review' => (bool) ($analysis['recommended_review'] ?? false),
                'explanation' => $this->cleanText($analysis['explanation'] ?? '', 1400),
            ],
            'source' => (string) $source,
            'model' => is_string($llm['model'] ?? null) ? Str::limit($llm['model'], 80, '') : null,
            'data_quality' => $qualityStatus,
            'evidence' => [
                'statistical' => $evidence['statistical'] ?? null,
                'machine_learning' => $evidence['machine_learning'] ?? null,
                'ensemble' => $evidence['ensemble'] ?? null,
                'expected_goals' => $evidence['expected_goals'] ?? [],
                'statistical_expected_goals' => $evidence['statistical_expected_goals'] ?? [],
                'disagreement' => $this->cleanList($evidence['disagreement'] ?? []),
                'missing_information' => $this->cleanList($evidence['missing_information'] ?? [], 12),
                'data_quality' => (string) ($evidence['data_quality'] ?? $qualityStatus),
                'market_glossary' => is_array($evidence['market_glossary'] ?? null) ? $evidence['market_glossary'] : [],
            ],
            'llm' => [
                'attempted' => (bool) ($llm['attempted'] ?? false),
                'latency_ms' => isset($llm['latency_ms']) ? (int) $llm['latency_ms'] : null,
                'cached' => (bool) ($llm['cached'] ?? false),
                'error_code' => is_string($llm['error_code'] ?? null) ? Str::limit($llm['error_code'], 60, '') : null,
                'prompt_tokens' => isset($llm['prompt_tokens']) ? (int) $llm['prompt_tokens'] : null,
                'completion_tokens' => isset($llm['completion_tokens']) ? (int) $llm['completion_tokens'] : null,
            ],
        ];
    }

    private function cleanText(mixed $value, int $limit): string
    {
        if (! is_string($value)) {
            return '';
        }

        $text = trim(strip_tags(preg_replace('/\s+/', ' ', $value) ?? ''));

        return Str::limit($text, $limit, '');
    }

    /**
     * @return array<int, string>
     */
    private function cleanList(mixed $values, int $limit = 8): array
    {
        if (! is_array($values)) {
            return [];
        }

        $clean = [];

        foreach ($values as $value) {
            $text = $this->cleanText($value, 260);

            if ($text === '' || in_array(mb_strtolower($text), ['none', 'none.', 'n/a', 'no disagreement'], true)) {
                continue;
            }

            if (! in_array($text, $clean, true)) {
                $clean[] = $text;
            }

            if (count($clean) >= $limit) {
                break;
            }
        }

        return $clean;
    }

    private function recordSkipped(Fixture $fixture, ?PredictionAnalysis $existing, string $message): PredictionAnalysis
    {
        Cache::forget('prediction-analysis:queued:'.$fixture->id);

        return PredictionAnalysis::updateOrCreate(
            ['fixture_id' => $fixture->id],
            [
                'status' => PredictionAnalysis::STATUS_SKIPPED,
                'error' => Str::limit($message, 500),
                'requested_at' => $existing?->requested_at ?? now(),
            ],
        );
    }

    private function recordFailure(Fixture $fixture, ?PredictionAnalysis $existing, string $message): PredictionAnalysis
    {
        // Release the request lock so a transient engine failure can be retried
        // immediately instead of waiting for the 15-minute lock to expire.
        Cache::forget('prediction-analysis:queued:'.$fixture->id);

        return PredictionAnalysis::updateOrCreate(
            ['fixture_id' => $fixture->id],
            [
                // Keep a previous good analysis visible when a refresh fails.
                'status' => $existing?->isCompleted() ? PredictionAnalysis::STATUS_COMPLETED : PredictionAnalysis::STATUS_FAILED,
                'error' => Str::limit($message, 500),
                'requested_at' => $existing?->requested_at ?? now(),
            ],
        );
    }

    private function safeError(Throwable $exception): string
    {
        return match (true) {
            $exception instanceof PredictionEngineException => $exception->getMessage(),
            $exception instanceof UnexpectedValueException => 'The analysis engine returned an unusable response.',
            default => 'AI analysis is temporarily unavailable.',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function health(): array
    {
        if (! $this->enabled()) {
            return ['available' => false, 'status' => 'disabled', 'model' => null, 'model_available' => false];
        }

        try {
            return $this->client->analysisHealth() + ['available' => true];
        } catch (Throwable) {
            return [
                'available' => false,
                'status' => 'unreachable',
                'model' => null,
                'model_available' => false,
            ];
        }
    }

    /**
     * @return array<string, int|string|null>
     */
    public function stats(): array
    {
        $query = PredictionAnalysis::query();

        return [
            'completed' => (clone $query)->where('status', PredictionAnalysis::STATUS_COMPLETED)->count(),
            'pending' => (clone $query)->where('status', PredictionAnalysis::STATUS_PENDING)->count(),
            'failed' => (clone $query)->where('status', PredictionAnalysis::STATUS_FAILED)->count(),
            'skipped' => (clone $query)->where('status', PredictionAnalysis::STATUS_SKIPPED)->count(),
            'qwen' => (clone $query)->where('source', 'qwen')->count(),
            'deterministic' => (clone $query)->where('source', 'deterministic')->count(),
            'last_completed_at' => (clone $query)->whereNotNull('completed_at')->max('completed_at'),
        ];
    }

    /**
     * @return Collection<int, PredictionAnalysis>
     */
    public function recent(int $limit = 6): Collection
    {
        return PredictionAnalysis::query()
            ->with('fixture.homeTeam', 'fixture.awayTeam')
            ->latest('completed_at')
            ->limit($limit)
            ->get();
    }
}
