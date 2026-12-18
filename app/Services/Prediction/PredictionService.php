<?php

namespace App\Services\Prediction;

use App\Enums\FixtureStatus;
use App\Enums\PredictionConfidence;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Models\SystemSetting;
use App\Services\PredictionNotificationDispatcher;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PredictionService
{
    public function __construct(
        private readonly PredictionEngineClient $client,
        private readonly FixtureFeatureBuilder $features,
        private readonly PredictionAnalyticsService $analytics,
        private readonly PredictionNotificationDispatcher $notifications,
        private readonly PredictionAnalysisService $analysis,
        private readonly MarketOddsResolver $oddsResolver,
    ) {}

    /**
     * Generate one prediction batch for fixtures that do not yet have a model output.
     *
     * @return array{fixtures: int, predictions: int, errors: array<int, string>}
     */
    public function generateForUpcoming(int $limit = 24, bool $force = false): array
    {
        $fixtures = Fixture::query()
            // Scope this to fixtures that are genuinely open for predictions.
            // The public "upcoming" scope also keeps live matches (and recently
            // started ones) so the desk stays populated, but ordering by
            // kickoff put those at the front of every batch and the limit was
            // applied before the isPredictionOpen() filter, so generation could
            // keep selecting the same unscoreable fixtures and return zero.
            ->where('status', FixtureStatus::Scheduled->value)
            ->where('kickoff_at', '>', now())
            ->real()
            ->with(['league', 'homeTeam', 'awayTeam'])
            ->when(! $force, function ($query): void {
                $refreshBefore = now()->subMinutes((int) config('betly.prediction_refresh_minutes', 120));

                // Score fixtures that have never been predicted, plus fixtures
                // whose last model run is stale. Without the second branch a
                // fixture keeps its first prediction forever and never picks
                // up new odds, line-ups or a newer model version.
                $query->where(function ($query) use ($refreshBefore): void {
                    $query->whereDoesntHave('predictions')
                        ->orWhereHas('predictions', fn ($query) => $query->where('generated_at', '<', $refreshBefore));
                });
            })
            ->orderBy('kickoff_at')
            ->limit($limit)
            ->get()
            ->filter(fn (Fixture $fixture): bool => $fixture->isPredictionOpen())
            ->values();

        return $this->generateForFixtures($fixtures);
    }

    /**
     * @param  Collection<int, Fixture>|array<int, Fixture>  $fixtures
     * @return array{fixtures: int, predictions: int, errors: array<int, string>}
     */
    public function generateForFixtures(Collection|array $fixtures): array
    {
        $fixtures = collect($fixtures);
        $stored = 0;
        $errors = [];
        $analysisQueue = [];

        if (PredictionMarket::query()->where('is_active', true)->doesntExist()) {
            $message = 'No active prediction markets are configured. Run `php artisan db:seed --class=PredictionMarketSeeder`.';

            SystemSetting::put('ai.last_error', $message, 'string', 'ai');
            Log::error('AI prediction generation skipped: no active markets', ['fixtures' => $fixtures->count()]);

            return [
                'fixtures' => $fixtures->count(),
                'predictions' => 0,
                'errors' => ['markets' => $message],
            ];
        }

        foreach ($fixtures->chunk(config('betly.batch_size', 12)) as $chunk) {
            $payloads = [];

            foreach ($chunk as $fixture) {
                if (! $fixture->isPredictionOpen()) {
                    continue;
                }

                try {
                    $payloads[$fixture->id] = $this->features->build($fixture);
                } catch (Throwable $exception) {
                    $errors[$fixture->id] = $exception->getMessage();
                }
            }

            if ($payloads === []) {
                continue;
            }

            try {
                $response = $this->client->predict(array_values($payloads));
            } catch (PredictionEngineException $exception) {
                foreach (array_keys($payloads) as $fixtureId) {
                    $errors[$fixtureId] = $exception->getMessage();
                }
                SystemSetting::put('ai.last_error', $exception->getMessage(), 'string', 'ai');

                continue;
            }

            $predictions = $response['predictions'] ?? [];

            if (! is_array($predictions) || $predictions === []) {
                $message = 'The AI engine returned no predictions for this batch.';
                foreach (array_keys($payloads) as $fixtureId) {
                    $errors[$fixtureId] = $message;
                }
                SystemSetting::put('ai.last_error', $message, 'string', 'ai');
                Log::error('AI engine returned an empty batch', [
                    'fixtures' => count($payloads),
                    'response_keys' => array_keys($response),
                ]);

                continue;
            }

            $storedBeforeBatch = $stored;

            foreach ($predictions as $predictionPayload) {
                $fixture = $chunk->firstWhere('id', (int) ($predictionPayload['fixture_id'] ?? 0));

                if (! $fixture) {
                    continue;
                }

                try {
                    $storedBefore = $stored;
                    $stored += $this->storePrediction($fixture, $predictionPayload);

                    if ($stored > $storedBefore) {
                        $analysisQueue[$fixture->id] = true;
                    }
                } catch (Throwable $exception) {
                    Log::error('Unable to store AI prediction', [
                        'fixture_id' => $fixture->id,
                        'error' => $exception->getMessage(),
                    ]);
                    $errors[$fixture->id] = $exception->getMessage();
                }
            }

            if ($stored === $storedBeforeBatch) {
                Log::warning('AI predictions were returned but none could be stored', [
                    'fixtures' => count($payloads),
                    'active_markets' => PredictionMarket::query()->where('is_active', true)->count(),
                ]);
            }

            $model = $response['model'] ?? [];
            SystemSetting::put('ai.last_run_at', now()->toIso8601String(), 'datetime', 'ai');
            SystemSetting::put('ai.last_model_version', (string) ($model['version'] ?? 'unknown'), 'string', 'ai');
            SystemSetting::put('ai.last_run_experimental', ! empty($model['experimental']) ? '1' : '0', 'boolean', 'ai');
        }

        if ($stored > 0 && $errors === []) {
            // Clear a stale outage message once a full batch succeeds so the
            // admin AI page stops showing an old failure as the current state.
            SystemSetting::put('ai.last_error', '', 'string', 'ai');
        }

        $this->analytics->clearCache();

        // Qwen review is queued after the mathematical output is committed so a
        // slow LLM can never delay or fail prediction generation.
        if ($analysisQueue !== [] && (bool) config('betly.analysis.auto', true)) {
            $limit = max(1, (int) config('betly.analysis.max_fixtures_per_run', 4));

            // Review only fixtures whose model output changed. request() checks
            // the stored input hash and skips unchanged reviews without an LLM
            // call, so this can safely run after every generation batch.
            foreach (array_slice(array_keys($analysisQueue), 0, $limit) as $fixtureId) {
                $fixture = $fixtures->firstWhere('id', $fixtureId);

                if ($fixture instanceof Fixture) {
                    // The review is best-effort: a queue, database or config
                    // problem here must never turn a successful prediction run
                    // into an error for the caller.
                    try {
                        $this->analysis->request($fixture, priority: true);
                    } catch (Throwable $exception) {
                        Log::warning('Prediction analysis could not be queued', [
                            'fixture_id' => $fixture->id,
                            'error' => $exception->getMessage(),
                        ]);
                    }
                }
            }
        }

        return [
            'fixtures' => $fixtures->count(),
            'predictions' => $stored,
            'errors' => $errors,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function storePrediction(Fixture $fixture, array $payload): int
    {
        return DB::transaction(function () use ($fixture, $payload): int {
            $stored = 0;
            $fixturePayload = $fixture->external_payload ?? [];
            $minimumValueEdge = (float) config('betly.minimum_value_edge', 3.0);
            $requireOdds = (bool) config('betly.require_odds_for_picks', false);
            $modelVersion = (string) ($payload['model_version'] ?? 'unknown');
            $experimental = (bool) ($payload['experimental'] ?? true);
            // A missing score comes from older engine versions; keep their
            // behaviour. A present but low score means the model only saw
            // league averages, so the output must not become the model call.
            $dataQuality = isset($payload['data_quality']) ? (float) $payload['data_quality'] : null;
            $hasReliableData = $dataQuality === null
                || $dataQuality >= (float) config('betly.minimum_data_quality', 0.25);

            foreach ($payload['markets'] ?? [] as $marketPayload) {
                $market = PredictionMarket::where('code', $marketPayload['code'] ?? '')->first();

                if (! $market || ! $market->is_active) {
                    continue;
                }

                $isLocked = Prediction::query()
                    ->where('fixture_id', $fixture->id)
                    ->where('prediction_market_id', $market->id)
                    ->whereNotNull('locked_at')
                    ->exists();

                if ($isLocked) {
                    // Locks freeze calls once a fixture starts so settlement
                    // cannot rewrite them. A fixture that is still open has a
                    // kick-off in the future, so any lock on it is stale — the
                    // provider moved the match after we published. Refresh the
                    // call rather than keep showing yesterday's pick.
                    Prediction::query()
                        ->where('fixture_id', $fixture->id)
                        ->where('prediction_market_id', $market->id)
                        ->whereNotNull('locked_at')
                        ->update(['locked_at' => null]);
                }

                $outcomes = collect($marketPayload['outcomes'] ?? [])
                    ->filter(fn (array $outcome): bool => (float) ($outcome['probability'] ?? 0) > 0)
                    ->sortByDesc('probability')
                    ->values();

                if ($outcomes->isEmpty()) {
                    continue;
                }

                $prices = $this->oddsResolver->pricesFor(
                    $fixturePayload,
                    $market->code,
                    $outcomes->pluck('code')->map(fn ($code): string => (string) $code)->all(),
                );

                $recommendedCode = $this->recommendedOutcomeCode(
                    $outcomes,
                    $prices,
                    $hasReliableData,
                    $minimumValueEdge,
                    $requireOdds,
                );
                $keepCodes = $outcomes->pluck('code')->all();

                Prediction::query()
                    ->where('fixture_id', $fixture->id)
                    ->where('prediction_market_id', $market->id)
                    ->whereNotIn('outcome_code', $keepCodes)
                    ->whereNull('locked_at')
                    ->delete();

                foreach ($outcomes as $outcome) {
                    $probability = round((float) $outcome['probability'], 2);
                    $pricing = $prices[(string) $outcome['code']] ?? null;
                    $bookmakerOdds = $pricing['odds'] ?? null;
                    $implied = $bookmakerOdds ? round(100 / $bookmakerOdds, 2) : null;
                    $edge = $bookmakerOdds && $implied !== null ? round($probability - $implied, 2) : null;
                    $confidence = PredictionConfidence::tryFrom((string) ($outcome['confidence'] ?? 'low')) ?? PredictionConfidence::Low;

                    $prediction = $this->upsertPrediction(
                        [
                            'fixture_id' => $fixture->id,
                            'prediction_market_id' => $market->id,
                            'outcome_code' => (string) $outcome['code'],
                        ],
                        [
                            'model_version' => $modelVersion,
                            'outcome_label' => (string) $outcome['label'],
                            'probability' => $probability,
                            'confidence' => $confidence,
                            ...(Prediction::hasDataQualityColumn() ? ['data_quality' => $dataQuality] : []),
                            'explanation' => (string) ($outcome['explanation'] ?? 'Statistical model output.'),
                            'odds' => $bookmakerOdds,
                            'implied_probability' => $implied,
                            'value_edge' => $edge,
                            'is_recommended' => $recommendedCode !== null && $outcome['code'] === $recommendedCode,
                            'is_experimental' => $experimental,
                            'generated_at' => now(),
                        ],
                    );

                    if ($prediction->is_recommended) {
                        $this->archivePendingHistory($prediction, $fixture);

                        if ($prediction->wasRecentlyCreated) {
                            DB::afterCommit(fn () => $this->notifications->published($prediction));
                        }
                    }

                    $stored++;
                }
            }

            return $stored;
        }, 3);
    }

    /**
     * Concurrent generators (queue workers, admin actions and CLI backfills)
     * can select the same fixture at once. When the winning process inserts
     * the row first, retry so the loser updates it instead of aborting.
     *
     * @param  array{fixture_id: int, prediction_market_id: int, outcome_code: string}  $key
     * @param  array<string, mixed>  $attributes
     */
    private function upsertPrediction(array $key, array $attributes): Prediction
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return Prediction::updateOrCreate($key, $attributes);
            } catch (QueryException $exception) {
                if ($attempt >= 5 || ! $this->isDuplicateWrite($exception)) {
                    throw $exception;
                }

                // Under REPEATABLE READ the re-read inside firstOrCreate can
                // still miss the row a competing transaction just committed.
                // A locking read bypasses the snapshot, so update it directly.
                $existing = Prediction::query()->where($key)->lockForUpdate()->first();

                if ($existing !== null) {
                    $existing->fill($attributes)->save();

                    return $existing;
                }
            }
        }
    }

    private function isDuplicateWrite(QueryException $exception): bool
    {
        return (string) ($exception->errorInfo[0] ?? '') === '23000'
            && (int) ($exception->errorInfo[1] ?? 0) === 1062;
    }

    private function archivePendingHistory(Prediction $prediction, Fixture $fixture): void
    {
        $fixture->loadMissing(['league', 'homeTeam', 'awayTeam', 'predictions']);
        $prediction->loadMissing('market');

        $history = PredictionHistory::firstOrNew(['prediction_id' => $prediction->id]);

        if ($history->exists && $history->status?->isSettled()) {
            return;
        }

        $this->saveHistory($history, [
            'fixture_id' => $fixture->id,
            'league_id' => $fixture->league_id,
            'fixture_label' => $fixture->fixtureLabel(),
            'league_name' => $fixture->league->name,
            'market_name' => $prediction->market->name,
            'market_category' => $prediction->market->category,
            'outcome_label' => $prediction->outcome_label,
            'probability' => $prediction->probability,
            'confidence' => $prediction->confidence->value,
            'status' => 'pending',
            'kickoff_at' => $fixture->kickoff_at,
            'settled_at' => null,
            'snapshot' => [
                'fixture' => $fixture->fixtureLabel(),
                'league' => $fixture->league->name,
                'market' => $prediction->market->name,
                'market_code' => $prediction->market->code,
                'prediction' => $prediction->outcome_label,
                'outcome_code' => $prediction->outcome_code,
                'probability' => (float) $prediction->probability,
                'confidence' => $prediction->confidence->value,
                'model_version' => $prediction->model_version,
                'odds' => $prediction->odds !== null ? (float) $prediction->odds : null,
                'implied_probability' => $prediction->implied_probability !== null ? (float) $prediction->implied_probability : null,
                'value_edge' => $prediction->value_edge !== null ? (float) $prediction->value_edge : null,
                'score' => null,
                'half_time' => null,
                'actual_outcome' => null,
                'published_at' => now()->toIso8601String(),
            ],
        ]);

        PredictionHistory::markPrimaryForFixture($fixture);
    }

    /**
     * A queue worker and a CLI backfill can archive the same recommended
     * prediction at once. The losing writer has to update the row the winner
     * inserted instead of failing the whole fixture batch.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function saveHistory(PredictionHistory $history, array $attributes): void
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                $history->fill($attributes)->save();

                return;
            } catch (QueryException $exception) {
                if ($attempt >= 5 || ! $this->isDuplicateWrite($exception)) {
                    throw $exception;
                }

                $existing = PredictionHistory::query()
                    ->where('prediction_id', $history->prediction_id)
                    ->lockForUpdate()
                    ->first();

                if ($existing === null) {
                    continue;
                }

                // Never rewrite a history row that has already been settled.
                if ($existing->status?->isSettled()) {
                    return;
                }

                $history = $existing;
            }
        }
    }

    /**
     * Value gate: a priced market only recommends an outcome with enough edge
     * over the best bookmaker price. Markets without any price fall back to
     * the model's most likely outcome unless odds are required.
     *
     * @param  Collection<int, array<string, mixed>>  $outcomes
     * @param  array<string, array{odds: float, source: string}>  $prices
     */
    private function recommendedOutcomeCode(
        Collection $outcomes,
        array $prices,
        bool $hasReliableData,
        float $minimumEdge,
        bool $requireOdds,
    ): ?string {
        if (! $hasReliableData) {
            return null;
        }

        if ($prices === []) {
            if ($requireOdds) {
                return null;
            }

            $code = $outcomes->first()['code'] ?? null;

            return $code !== null ? (string) $code : null;
        }

        $best = null;

        foreach ($outcomes as $outcome) {
            $price = $prices[(string) $outcome['code']]['odds'] ?? null;

            if ($price === null) {
                continue;
            }

            $edge = (float) $outcome['probability'] - (100 / $price);

            if ($edge < $minimumEdge) {
                continue;
            }

            if ($best === null || $edge > $best['edge']) {
                $best = [
                    'code' => (string) $outcome['code'],
                    'edge' => $edge,
                    'probability' => (float) $outcome['probability'],
                ];
            }
        }

        return $best['code'] ?? null;
    }

    public function lockStartedPredictions(): int
    {
        return Prediction::query()
            ->whereNull('locked_at')
            ->whereHas('fixture', fn ($query) => $query->where('kickoff_at', '<=', now()))
            ->update(['locked_at' => now()]);
    }

    public function engineModelInfo(): array
    {
        try {
            return $this->client->modelInfo() + ['available' => true];
        } catch (Throwable $exception) {
            return [
                'available' => false,
                'error' => $exception->getMessage(),
                'version' => 'unavailable',
                'trained' => false,
                'experimental' => true,
            ];
        }
    }

    public function engineHealth(): array
    {
        try {
            return $this->client->health() + ['available' => true];
        } catch (Throwable $exception) {
            return ['available' => false, 'error' => $exception->getMessage(), 'status' => 'unavailable'];
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $matches
     */
    /**
     * @param  array<int, array<string, mixed>>  $matches
     * @return array<string, mixed>
     */
    public function backtest(array $matches, int $folds = 4): array
    {
        return $this->client->backtest($matches, $folds);
    }

    public function train(array $matches, string $notes = 'demo'): array
    {
        $result = $this->client->train($matches, $notes);

        SystemSetting::put('ai.last_trained_at', now()->toIso8601String(), 'datetime', 'ai');
        SystemSetting::put('ai.last_training_samples', (string) ($result['samples'] ?? 0), 'integer', 'ai');

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function trainEncoded(string $json): array
    {
        $result = $this->client->trainEncoded($json);

        SystemSetting::put('ai.last_trained_at', now()->toIso8601String(), 'datetime', 'ai');
        SystemSetting::put('ai.last_training_samples', (string) ($result['samples'] ?? 0), 'integer', 'ai');

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function backtestEncoded(string $json): array
    {
        return $this->client->backtestEncoded($json);
    }
}
