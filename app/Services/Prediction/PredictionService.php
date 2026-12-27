<?php

namespace App\Services\Prediction;

use App\Enums\FixtureStatus;
use App\Enums\PredictionConfidence;
use App\Enums\PredictionStatus;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Models\SystemSetting;
use App\Services\Bookmakers\BookmakerManager;
use App\Services\PredictionNotificationDispatcher;
use App\Support\SportCatalog;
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
        private readonly BookmakerManager $bookmakers,
    ) {}

    /**
     * Generate one prediction batch for fixtures that do not yet have a model output.
     *
     * @return array{fixtures: int, predictions: int, errors: array<int, string>}
     */
    public function generateForUpcoming(int $limit = 24, bool $force = false, ?string $sport = null): array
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
            ->whereIn('sport', SportCatalog::keys())
            ->real()
            ->when($sport !== null && trim($sport) !== '', fn ($query) => $query->where('sport', strtolower(trim((string) $sport))))
            ->with(['league', 'homeTeam', 'awayTeam'])
            ->when(! $force, function ($query): void {
                $refreshBefore = now()->subMinutes((int) config('betly.prediction_refresh_minutes', 25));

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
    public function generateForFixtures(Collection|array $fixtures, bool $allowClosed = false): array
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
                if (! $allowClosed && ! $fixture->isPredictionOpen()) {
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

                    if ($stored > $storedBefore && ($fixture->sport ?: $fixture->league?->sport ?: 'football') === 'football') {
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
     * Backfill newly supported markets for recently finished fixtures without
     * rewriting any prediction market that already exists for the fixture.
     *
     * @param  Collection<int, Fixture>|array<int, Fixture>  $fixtures
     * @return array{fixtures: int, predictions: int, errors: array<int, string>}
     */
    public function generateMissingMarketsForHistoricalFixtures(Collection|array $fixtures): array
    {
        $fixtures = collect($fixtures);
        $stored = 0;
        $errors = [];

        foreach ($fixtures->chunk(config('betly.batch_size', 12)) as $chunk) {
            $payloads = [];

            foreach ($chunk as $fixture) {
                try {
                    // Standings/features strictly before kick-off; historical
                    // results must not leak current league tables backwards.
                    $payloads[$fixture->id] = $this->features->build($fixture, null, null, false);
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

                continue;
            }

            foreach ($response['predictions'] ?? [] as $predictionPayload) {
                $fixture = $chunk->firstWhere('id', (int) ($predictionPayload['fixture_id'] ?? 0));

                if (! $fixture) {
                    continue;
                }

                try {
                    $stored += $this->storePrediction($fixture, $predictionPayload, skipExistingMarkets: true);
                } catch (Throwable $exception) {
                    $errors[$fixture->id] = $exception->getMessage();
                    Log::error('Unable to backfill historical markets', [
                        'fixture_id' => $fixture->id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }
        }

        if ($stored > 0) {
            $this->analytics->clearCache();
        }

        return [
            'fixtures' => $fixtures->count(),
            'predictions' => $stored,
            'errors' => $errors,
        ];
    }

    /**
     * Rebuild the recommended flag on every unlocked prediction from the stored
     * model probabilities, then align pending history with those picks.
     *
     * Generation already follows the favourite, but this repairs rows written
     * by older value-gate builds and acts as a scheduled safety net so a bad
     * recommendation can never stay live on the board.
     *
     * @return array{fixtures: int, changed_predictions: int, recommended: int, cleared: int, removed_predictions: int, stale_pending_history: int}
     */
    public function repairUnlockedRecommendations(bool $apply = true): array
    {
        $result = [
            'fixtures' => 0,
            'changed_predictions' => 0,
            'recommended' => 0,
            'cleared' => 0,
            'removed_predictions' => 0,
            'stale_pending_history' => 0,
        ];

        $minimumQuality = (float) config('betly.minimum_data_quality', 0.25);
        $requireOdds = (bool) config('betly.require_odds_for_picks', false);

        Fixture::query()
            ->whereHas('predictions', fn ($query) => $query->whereNull('locked_at'))
            ->chunkById(100, function (Collection $fixtures) use ($apply, $minimumQuality, $requireOdds, &$result): void {
                foreach ($fixtures as $fixture) {
                    $groups = Prediction::query()
                        ->where('fixture_id', $fixture->id)
                        ->whereNull('locked_at')
                        ->with('market')
                        ->get()
                        ->groupBy('prediction_market_id');

                    if ($groups->isEmpty()) {
                        continue;
                    }

                    $result['fixtures']++;
                    $recommendedPredictions = collect();
                    $removedIds = collect();
                    $historyChanged = false;

                    foreach ($groups as $marketPredictions) {
                        $marketCode = (string) ($marketPredictions->first()->market?->code ?? '');
                        $unsupported = $marketPredictions->reject(
                            fn (Prediction $prediction): bool => $this->bookmakerSupportsOutcome(
                                $fixture,
                                $marketCode,
                                (string) $prediction->outcome_code,
                                $prediction->line,
                            ),
                        );

                        if ($unsupported->isNotEmpty()) {
                            $unsupportedIds = $unsupported->pluck('id');
                            $removedIds = $removedIds->merge($unsupportedIds);

                            if ($unsupported->where('is_recommended', true)->isNotEmpty()) {
                                $historyChanged = true;
                            }

                            $result['removed_predictions'] += $unsupported->count();
                            $result['cleared'] += $unsupported->where('is_recommended', true)->count();

                            $marketPredictions = $marketPredictions
                                ->whereNotIn('id', $unsupportedIds)
                                ->values();

                            if ($marketPredictions->isEmpty()) {
                                continue;
                            }
                        }

                        $reliable = $marketPredictions->contains(fn (Prediction $prediction): bool => $prediction->data_quality === null
                            || (float) $prediction->data_quality >= $minimumQuality);
                        $hasOdds = $marketPredictions->contains(fn (Prediction $prediction): bool => $prediction->odds !== null);
                        $top = $marketPredictions
                            ->sortByDesc(fn (Prediction $prediction): float => (float) $prediction->probability)
                            ->first();

                        $shouldRecommend = $top !== null && $this->shouldRecommendOutcome(
                            $marketCode,
                            (float) $top->probability,
                            $top->confidence,
                            $reliable,
                            $hasOdds,
                            $requireOdds,
                            $fixture,
                            $top->outcome_code,
                            $top->line,
                        ) ? $top : null;

                        if ($shouldRecommend !== null) {
                            $recommendedPredictions->push($shouldRecommend);
                        }

                        foreach ($marketPredictions as $prediction) {
                            $isRecommended = $shouldRecommend !== null && $prediction->id === $shouldRecommend->id;

                            if ((bool) $prediction->is_recommended === $isRecommended) {
                                continue;
                            }

                            $result['changed_predictions']++;
                            $historyChanged = true;

                            if ($isRecommended) {
                                $result['recommended']++;
                            } else {
                                $result['cleared']++;
                            }

                            if ($apply) {
                                $prediction->is_recommended = $isRecommended;
                                $prediction->save();
                            }
                        }
                    }

                    if (! $apply) {
                        continue;
                    }

                    if ($removedIds->isNotEmpty()) {
                        foreach ($removedIds->chunk(500) as $batch) {
                            $batchIds = $batch->values()->all();
                            PredictionHistory::query()
                                ->whereIn('prediction_id', $batchIds)
                                ->where('status', PredictionStatus::Pending->value)
                                ->delete();
                            Prediction::query()->whereIn('id', $batchIds)->delete();
                        }
                    }

                    if ($historyChanged) {
                        foreach ($recommendedPredictions as $prediction) {
                            $this->archivePendingHistory($prediction, $fixture, false);
                        }

                        PredictionHistory::markPrimaryForFixture($fixture);
                        $result['stale_pending_history'] += PredictionHistory::pruneStalePendingForFixture($fixture);
                    }
                }
            });

        // Also drop excluded recommendations from locked/finished fixtures so
        // markets we cannot settle never stay as a public headline result.
        $excludedMarkets = array_values((array) config('betly.never_recommend_markets', []));
        $excludedOutcomes = (array) config('betly.never_recommend_outcomes', []);
        $excludedPredictions = Prediction::query()
            ->where('is_recommended', true)
            ->where(function ($query) use ($excludedMarkets, $excludedOutcomes): void {
                $query->where(function ($inner) use ($excludedMarkets, $excludedOutcomes): void {
                    if ($excludedMarkets !== []) {
                        $inner->whereHas('market', fn ($market) => $market->whereIn('code', $excludedMarkets));
                    }

                    foreach ($excludedOutcomes as $marketCode => $outcomes) {
                        $outcomes = array_values((array) $outcomes);

                        if ($outcomes === []) {
                            continue;
                        }

                        $inner->orWhere(function ($outcome) use ($marketCode, $outcomes): void {
                            $outcome->whereHas('market', fn ($market) => $market->where('code', $marketCode))
                                ->whereIn('outcome_code', $outcomes);
                        });
                    }
                });
            })
            ->get(['id', 'fixture_id']);

        if ($excludedPredictions->isNotEmpty()) {
            $result['changed_predictions'] += $excludedPredictions->count();
            $result['cleared'] += $excludedPredictions->count();

            if ($apply) {
                $excludedIds = $excludedPredictions->pluck('id');
                Prediction::query()->whereIn('id', $excludedIds)->update(['is_recommended' => false]);
                PredictionHistory::query()->whereIn('prediction_id', $excludedIds)->delete();

                if ($excludedMarkets !== []) {
                    $staleHistoryIds = PredictionHistory::query()
                        ->get(['id', 'snapshot'])
                        ->filter(fn (PredictionHistory $history): bool => in_array(
                            (string) ($history->snapshot['market_code'] ?? ''),
                            $excludedMarkets,
                            true,
                        ))
                        ->pluck('id');

                    if ($staleHistoryIds->isNotEmpty()) {
                        PredictionHistory::query()->whereIn('id', $staleHistoryIds)->delete();
                    }
                }

                foreach ($excludedPredictions->pluck('fixture_id')->unique() as $fixtureId) {
                    $fixture = Fixture::query()->find($fixtureId);

                    if ($fixture !== null) {
                        PredictionHistory::markPrimaryForFixture($fixture);
                    }
                }
            }
        }

        // Also clear orphaned pending rows left behind by older builds on
        // locked/finished fixtures, where the recommended pick can no longer
        // change but a discarded value-gate pick is still sitting as pending.
        $staleQuery = fn () => PredictionHistory::query()
            ->where('status', PredictionStatus::Pending->value)
            ->whereNotNull('prediction_id')
            ->whereHas('prediction', fn ($query) => $query->where('is_recommended', false));

        $staleFound = $staleQuery()->count();

        if ($apply) {
            $staleFound = $staleQuery()->delete();
        }

        $result['stale_pending_history'] += $staleFound;

        return $result;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function storePrediction(Fixture $fixture, array $payload, bool $skipExistingMarkets = false): int
    {
        return DB::transaction(function () use ($fixture, $payload, $skipExistingMarkets): int {
            $existingMarketIds = $skipExistingMarkets
                ? Prediction::query()
                    ->where('fixture_id', $fixture->id)
                    ->pluck('prediction_market_id')
                    ->unique()
                : collect();
            $stored = 0;
            $fixturePayload = $fixture->external_payload ?? [];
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

                if ($skipExistingMarkets && $existingMarketIds->contains($market->id)) {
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

                $rawOutcomes = collect($marketPayload['outcomes'] ?? [])
                    ->filter(fn (array $outcome): bool => (float) ($outcome['probability'] ?? 0) > 0)
                    ->values();

                $outcomes = $rawOutcomes
                    ->filter(fn (array $outcome): bool => $this->bookmakerSupportsOutcome(
                        $fixture,
                        (string) $market->code,
                        (string) ($outcome['code'] ?? ''),
                        isset($outcome['line']) && is_numeric($outcome['line']) ? (float) $outcome['line'] : null,
                    ))
                    ->sortByDesc('probability')
                    ->values();

                if ($outcomes->isEmpty()) {
                    if ($rawOutcomes->isNotEmpty()) {
                        Prediction::query()
                            ->where('fixture_id', $fixture->id)
                            ->where('prediction_market_id', $market->id)
                            ->whereNull('locked_at')
                            ->delete();
                    }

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
                    $requireOdds,
                    (string) $market->code,
                    $fixture,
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
                            'line' => isset($outcome['line']) && is_numeric($outcome['line']) ? round((float) $outcome['line'], 2) : null,
                            'predicted_value' => isset($outcome['predicted_value']) && is_numeric($outcome['predicted_value']) ? round((float) $outcome['predicted_value'], 4) : null,
                            'residual_std' => isset($outcome['residual_std']) && is_numeric($outcome['residual_std']) ? round((float) $outcome['residual_std'], 4) : null,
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

                        if ($prediction->wasRecentlyCreated && ! $skipExistingMarkets) {
                            DB::afterCommit(fn () => $this->notifications->published($prediction));
                        }
                    }

                    $stored++;
                }
            }

            // A refresh can change which outcome is the model's most likely
            // call. Drop the stale pending archive rows left behind by a
            // previous recommendation so they never masquerade as open picks.
            PredictionHistory::pruneStalePendingForFixture($fixture);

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

    private function archivePendingHistory(Prediction $prediction, Fixture $fixture, bool $updatePrimary = true): void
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
            'sport' => $fixture->sport ?: ($fixture->league->sport ?? 'football'),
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
                'line' => $prediction->line !== null ? (float) $prediction->line : null,
                'predicted_value' => $prediction->predicted_value !== null ? (float) $prediction->predicted_value : null,
                'residual_std' => $prediction->residual_std !== null ? (float) $prediction->residual_std : null,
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

        if ($updatePrimary) {
            PredictionHistory::markPrimaryForFixture($fixture);
        }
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
     * Recommend the model's most likely outcome.
     *
     * Bookmaker odds only populate the informational value edge; they must
     * never replace the model's favourite with a longer-priced outcome. The
     * previous value gate published 13% home wins over 70% favourites, which
     * made the public record look far worse than the underlying model.
     *
     * @param  Collection<int, array<string, mixed>>  $outcomes
     * @param  array<string, array{odds: float, source: string}>  $prices
     */
    private function recommendedOutcomeCode(
        Collection $outcomes,
        array $prices,
        bool $hasReliableData,
        bool $requireOdds,
        string $marketCode,
        ?Fixture $fixture = null,
    ): ?string {
        $top = $outcomes
            ->sortByDesc(fn (array $outcome): float => (float) ($outcome['probability'] ?? 0))
            ->first();

        if ($top === null) {
            return null;
        }

        $confidence = PredictionConfidence::tryFrom((string) ($top['confidence'] ?? 'low')) ?? PredictionConfidence::Low;
        $code = $top['code'] ?? null;
        $line = isset($top['line']) && is_numeric($top['line']) ? (float) $top['line'] : null;

        if (! $this->shouldRecommendOutcome(
            $marketCode,
            (float) ($top['probability'] ?? 0),
            $confidence,
            $hasReliableData,
            $prices !== [],
            $requireOdds,
            $fixture,
            $code !== null ? (string) $code : null,
            $line,
        )) {
            return null;
        }

        return $code !== null ? (string) $code : null;
    }

    /**
     * Keep weak or near-coin-flip outcomes on the board without calling them
     * a recommended pick.
     */
    private function shouldRecommendOutcome(
        string $marketCode,
        float $probability,
        ?PredictionConfidence $confidence,
        bool $hasReliableData,
        bool $hasOdds,
        bool $requireOdds,
        ?Fixture $fixture = null,
        ?string $outcomeCode = null,
        ?float $line = null,
    ): bool {
        if (! $hasReliableData) {
            return false;
        }

        if (! $this->supportsDirectRecommendation($marketCode, $fixture, $outcomeCode, $line)) {
            return false;
        }

        if ($requireOdds && ! $hasOdds) {
            return false;
        }

        if (in_array($marketCode, (array) config('betly.never_recommend_markets', ['correct_score', 'htft']), true)) {
            return false;
        }

        $blockedOutcomes = (array) config('betly.never_recommend_outcomes.'.$marketCode, []);

        if ($outcomeCode !== null && in_array($outcomeCode, $blockedOutcomes, true)) {
            return false;
        }

        if ($probability < (float) config('betly.minimum_recommended_probability', 40)) {
            return false;
        }

        return in_array($confidence, [PredictionConfidence::High, PredictionConfidence::Medium], true);
    }

    /**
     * Do not publish a "recommended pick" for a market none of the enabled
     * bookmakers can actually turn into a direct code. Those probabilities can
     * still appear on the analysis board, but every headline pick and builder
     * recommendation must be something a user can act on.
     */
    /**
     * Only store predictions for selections at least one enabled bookmaker
     * actually lists for this fixture. This keeps every model output aligned
     * with the bookmaker market instead of publishing unpriced selections.
     */
    private function bookmakerSupportsOutcome(
        Fixture $fixture,
        string $marketCode,
        string $outcomeCode,
        ?float $line = null,
    ): bool {
        if ($this->bookmakers->enabled()->isEmpty()) {
            return true;
        }

        return $this->bookmakers->supportsDirectSelection(
            $fixture,
            $marketCode,
            $outcomeCode,
            $line,
            false,
        );
    }

    private function supportsDirectRecommendation(
        string $marketCode,
        ?Fixture $fixture = null,
        ?string $outcomeCode = null,
        ?float $line = null,
    ): bool {
        if ($this->bookmakers->enabled()->isEmpty()) {
            return true;
        }

        if ($fixture !== null) {
            // Recommendations may cover far-future fixtures for analysis, so do
            // not apply the 45-day booking window here. Fixture coverage, market
            // support and the exact outcome/line all have to line up, otherwise
            // the pick might not be playable at any bookmaker.
            return $this->bookmakers->directBookmakersForSelection(
                $fixture,
                $marketCode,
                $outcomeCode,
                $line,
                false,
            ) !== [];
        }

        return in_array($marketCode, $this->bookmakers->directlyBookableMarketCodes(), true);
    }

    /**
     * Refresh every unlocked prediction's displayed best odds, implied
     * probability and value edge from the latest bookmaker market snapshots.
     * Called after a bookmaker crawl so the model probability and the
     * bookmaker price on screen always come from the same crawl.
     */
    public function refreshOddsForFixture(Fixture $fixture): int
    {
        $predictions = Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->whereNull('locked_at')
            ->with('market')
            ->get();

        if ($predictions->isEmpty()) {
            return 0;
        }

        $payload = is_array($fixture->external_payload ?? null) ? $fixture->external_payload : [];
        $updated = 0;

        foreach ($predictions->groupBy(fn (Prediction $prediction): string => (string) ($prediction->market?->code ?? '')) as $marketCode => $group) {
            if ($marketCode === '') {
                continue;
            }

            $outcomeCodes = $group
                ->pluck('outcome_code')
                ->filter()
                ->map(fn (mixed $code): string => (string) $code)
                ->unique()
                ->values()
                ->all();

            $prices = $this->oddsResolver->pricesFor($payload, $marketCode, $outcomeCodes);

            foreach ($group as $prediction) {
                $price = $prices[(string) $prediction->outcome_code]['odds'] ?? null;
                $odds = $price !== null ? round((float) $price, 3) : null;
                $implied = $odds !== null ? round(100 / $odds, 2) : null;
                $edge = $odds !== null ? round((float) $prediction->probability - $implied, 2) : null;

                $currentOdds = $prediction->odds !== null ? round((float) $prediction->odds, 3) : null;
                $currentImplied = $prediction->implied_probability !== null ? round((float) $prediction->implied_probability, 2) : null;
                $currentEdge = $prediction->value_edge !== null ? round((float) $prediction->value_edge, 2) : null;

                if ($currentOdds === $odds && $currentImplied === $implied && $currentEdge === $edge) {
                    continue;
                }

                $prediction->forceFill([
                    'odds' => $odds,
                    'implied_probability' => $implied,
                    'value_edge' => $edge,
                ])->save();

                $updated++;
            }
        }

        return $updated;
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
