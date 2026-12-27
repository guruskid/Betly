<?php

namespace App\Console\Commands;

use App\Models\Fixture;
use App\Services\Bookmakers\Bet9jaBooker;
use App\Services\Bookmakers\BetKingBooker;
use App\Services\Bookmakers\SportyBetBooker;
use App\Services\Prediction\PredictionService;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('betly:sync-market-odds {--days=7 : Days ahead to enrich} {--limit=120 : Maximum fixtures per run} {--sport= : Only crawl one sport} {--force : Refresh even recently crawled fixtures}')]
#[Description('Attach current bookmaker odds to upcoming fixtures for live model features.')]
class SyncMarketOdds extends Command
{
    public function handle(
        Bet9jaBooker $bet9ja,
        BetKingBooker $betKing,
        SportyBetBooker $sportyBet,
        PredictionService $predictions,
    ): int {
        $days = max(1, min(45, (int) $this->option('days')));
        $limit = max(1, min(5000, (int) $this->option('limit')));
        $sportFilter = strtolower(trim((string) $this->option('sport')));
        $force = (bool) $this->option('force');

        $fixtures = Fixture::query()
            ->upcoming()
            ->real()
            ->whereBetween('kickoff_at', [now(), now()->addDays($days)])
            ->when($sportFilter !== '', fn ($query) => $query->whereRaw('LOWER(sport) = ?', [$sportFilter]))
            ->get()
            ->filter(function (Fixture $fixture) use ($force): bool {
                if ($force) {
                    return true;
                }

                $payload = $fixture->external_payload ?? [];
                $map = data_get($payload, 'odds_bookmakers');

                if (! is_array($map) || $map === []) {
                    $attempted = data_get($payload, 'odds_attempted_at');

                    return ! is_string($attempted)
                        || Carbon::parse($attempted)->lt(now()->subMinutes(30));
                }

                $allComplete = collect($map)->every(
                    fn (mixed $snapshot): bool => is_array($snapshot)
                        && ($snapshot['markets_complete'] ?? false) === true,
                );

                if (! $allComplete) {
                    return true;
                }

                $updated = data_get($payload, 'odds_updated_at');

                return ! is_string($updated)
                    || Carbon::parse($updated)->lt(now()->subHours(6));
            })
            ->sortBy(fn (Fixture $fixture): string => sprintf(
                '%d-%010d',
                (is_array(data_get($fixture->external_payload ?? [], 'odds_bookmakers'))
                    && data_get($fixture->external_payload ?? [], 'odds_bookmakers') !== []) ? 1 : 0,
                $fixture->kickoff_at->timestamp,
            ))
            ->take($limit)
            ->values()
            ->load(['league', 'homeTeam', 'awayTeam']);

        $updated = 0;
        $missing = 0;
        $bet9jaAvailable = true;
        $sportyBetAvailable = true;

        // Bulk-crawl the full SportyBet market card once for the whole batch.
        // Only basketball/boxing use the sport-specific parsers.
        $bulkSportyFixtures = $fixtures->reject(
            fn (Fixture $fixture): bool => in_array(strtolower((string) $fixture->sport), ['basketball', 'boxing'], true),
        )->values();
        $sportyBetBulk = [];
        $sportyBetBulkLoaded = false;

        if ($bulkSportyFixtures->isNotEmpty()) {
            try {
                $sportyBetBulk = $sportyBet->marketOddsForFixtures($bulkSportyFixtures);
                $sportyBetBulkLoaded = $sportyBetBulk !== [];
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $betKingBulk = [];
        $betKingBulkLoaded = false;

        if ($bulkSportyFixtures->isNotEmpty()) {
            try {
                $betKingBulk = $betKing->marketOddsForFixtures($bulkSportyFixtures);
                $betKingBulkLoaded = $betKingBulk !== [];
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        foreach ($fixtures as $fixture) {
            if (strtolower((string) $fixture->sport) === 'boxing') {
                // Boxing winner odds are refreshed by betly:import-boxing-fixtures.
                continue;
            }

            if (strtolower((string) $fixture->sport) === 'basketball') {
                // Basketball lines are sport-specific: SportyBet exposes them
                // on its event detail endpoint and Bet9ja uses B_* keys.
                $sportyBetBasketball = $this->safe(fn () => $sportyBet->basketballOddsFor($fixture));
                $bet9jaBasketball = $this->safe(fn () => $bet9ja->basketballOddsFor($fixture));
                $basketball = array_filter([
                    'sportybet' => $sportyBetBasketball,
                    'bet9ja' => $bet9jaBasketball,
                ]);

                if ($basketball === []) {
                    $payload = $fixture->external_payload ?? [];
                    $payload['odds_attempted_at'] = now()->toIso8601String();
                    $fixture->forceFill(['external_payload' => $payload])->save();
                    $predictions->refreshOddsForFixture($fixture->fresh());
                    $missing++;

                    continue;
                }

                $payload = $fixture->external_payload ?? [];
                $payload['basketball_odds'] = $basketball;
                $payload['odds_source'] = array_key_first($basketball);
                $payload['odds_updated_at'] = now()->toIso8601String();
                $fixture->forceFill(['external_payload' => $payload])->save();
                $predictions->refreshOddsForFixture($fixture->fresh());
                $updated++;

                continue;
            }

            // Verify all three bookmakers: a line only one of them hides is
            // still playable elsewhere, but knowing who offers what is what
            // keeps Keystone honest.
            $previous = data_get($fixture->external_payload ?? [], 'odds_bookmakers', []);
            $previous = is_array($previous) ? $previous : [];

            $bet9jaOdds = null;
            $betKingOdds = null;
            $sportyBetOdds = null;
            $bet9jaErrored = ! $bet9jaAvailable;
            $betKingErrored = false;
            $sportyBetErrored = ! $sportyBetAvailable;

            if ($bet9jaAvailable) {
                try {
                    $bet9jaOdds = $bet9ja->marketOddsFor($fixture);
                } catch (Throwable $exception) {
                    // Bet9ja rejects non-Nigerian datacenter IPs with HTTP 403.
                    // Skip it for the rest of this crawl instead of paying that
                    // timeout on every fixture.
                    $bet9jaAvailable = false;
                    $bet9jaErrored = true;
                    report($exception);
                }
            }

            try {
                if ($betKingBulkLoaded) {
                    $betKingOdds = $betKingBulk[$fixture->id] ?? null;
                } else {
                    $betKingOdds = $betKing->goalLineOddsFor($fixture);
                }
            } catch (Throwable $exception) {
                $betKingErrored = true;
                report($exception);
            }

            if ($sportyBetAvailable) {
                if ($sportyBetBulkLoaded) {
                    $sportyBetOdds = $sportyBetBulk[$fixture->id] ?? null;
                } else {
                    try {
                        $sportyBetOdds = $sportyBet->marketOddsFor($fixture);
                    } catch (Throwable $exception) {
                        $sportyBetAvailable = false;
                        $sportyBetErrored = true;
                        report($exception);
                    }
                }
            }

            // A temporary timeout or rate limit must not wipe out a bookmaker
            // snapshot we already verified; keep the previous answer for that
            // bookmaker until the next successful crawl. A clean null answer
            // means the bookmaker is not listing the fixture, so drop it.
            $bookmakers = array_filter([
                'bet9ja' => $bet9jaOdds ?? ($bet9jaErrored && is_array($previous['bet9ja'] ?? null) ? $previous['bet9ja'] : null),
                'betking' => $betKingOdds ?? ($betKingErrored && is_array($previous['betking'] ?? null) ? $previous['betking'] : null),
                'sportybet' => $sportyBetOdds ?? ($sportyBetErrored && is_array($previous['sportybet'] ?? null) ? $previous['sportybet'] : null),
            ]);

            if ($bookmakers === []) {
                $payload = $fixture->external_payload ?? [];
                unset($payload['odds'], $payload['odds_source'], $payload['odds_bookmakers'], $payload['odds_updated_at']);
                $payload['odds_attempted_at'] = now()->toIso8601String();
                $fixture->forceFill(['external_payload' => $payload])->save();
                $predictions->refreshOddsForFixture($fixture->fresh());
                $missing++;

                continue;
            }

            $payload = $fixture->external_payload ?? [];
            $payload['odds'] = $bet9jaOdds ?? reset($bookmakers);
            $payload['odds_source'] = $bet9jaOdds !== null ? 'bet9ja' : array_key_first($bookmakers);
            $payload['odds_bookmakers'] = $bookmakers;
            $payload['odds_updated_at'] = now()->toIso8601String();

            $fixture->forceFill(['external_payload' => $payload])->save();
            $predictions->refreshOddsForFixture($fixture->fresh());
            $updated++;
        }

        // Keep published predictions aligned with the freshly crawled market
        // list and remove any pick the bookmakers stopped listing.
        if ($updated > 0 || $missing > 0) {
            $predictions->repairUnlockedRecommendations();
        }

        $this->table(
            ['Fixtures checked', 'Odds attached', 'Not listed'],
            [[$fixtures->count(), $updated, $missing]],
        );

        return self::SUCCESS;
    }

    /**
     * One bookmaker failing must not block the other two.
     *
     * @template T
     *
     * @param  callable(): T|null  $callback
     * @return array<string, mixed>|null
     */
    private function safe(callable $callback): ?array
    {
        try {
            $result = $callback();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        return is_array($result) ? $result : null;
    }
}
