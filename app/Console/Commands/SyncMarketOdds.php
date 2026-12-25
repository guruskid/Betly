<?php

namespace App\Console\Commands;

use App\Models\Fixture;
use App\Services\Bookmakers\Bet9jaBooker;
use App\Services\Bookmakers\BetKingBooker;
use App\Services\Bookmakers\SportyBetBooker;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('betly:sync-market-odds {--days=7 : Days ahead to enrich} {--limit=120 : Maximum fixtures per run}')]
#[Description('Attach current bookmaker odds to upcoming fixtures for live model features.')]
class SyncMarketOdds extends Command
{
    public function handle(
        Bet9jaBooker $bet9ja,
        BetKingBooker $betKing,
        SportyBetBooker $sportyBet,
    ): int {
        $days = max(1, min(30, (int) $this->option('days')));
        $limit = max(1, min(500, (int) $this->option('limit')));

        $fixtures = Fixture::query()
            ->upcoming()
            ->real()
            ->whereBetween('kickoff_at', [now(), now()->addDays($days)])
            ->get()
            ->filter(function (Fixture $fixture): bool {
                $payload = $fixture->external_payload ?? [];
                $map = data_get($payload, 'odds_bookmakers');

                if (! is_array($map) || $map === []) {
                    $attempted = data_get($payload, 'odds_attempted_at');

                    return ! is_string($attempted)
                        || Carbon::parse($attempted)->lt(now()->subMinutes(30));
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
                    $missing++;

                    continue;
                }

                $payload = $fixture->external_payload ?? [];
                $payload['basketball_odds'] = $basketball;
                $payload['odds_source'] = array_key_first($basketball);
                $payload['odds_updated_at'] = now()->toIso8601String();
                $fixture->forceFill(['external_payload' => $payload])->save();
                $updated++;

                continue;
            }

            // Verify all three bookmakers: a line only one of them hides is
            // still playable elsewhere, but knowing who offers what is what
            // keeps Keystone honest.
            $bet9jaOdds = $this->safe(fn () => $bet9ja->marketOddsFor($fixture));
            $betKingOdds = $this->safe(fn () => $betKing->goalLineOddsFor($fixture));
            $sportyBetOdds = $this->safe(fn () => $sportyBet->goalLineOddsFor($fixture));

            $bookmakers = array_filter([
                'bet9ja' => $bet9jaOdds,
                'betking' => $betKingOdds,
                'sportybet' => $sportyBetOdds,
            ]);

            if ($bookmakers === []) {
                $payload = $fixture->external_payload ?? [];
                $payload['odds_attempted_at'] = now()->toIso8601String();
                $fixture->forceFill(['external_payload' => $payload])->save();
                $missing++;

                continue;
            }

            $payload = $fixture->external_payload ?? [];
            $payload['odds'] = $bet9jaOdds ?? reset($bookmakers);
            $payload['odds_source'] = $bet9jaOdds !== null ? 'bet9ja' : array_key_first($bookmakers);
            $payload['odds_bookmakers'] = $bookmakers;
            $payload['odds_updated_at'] = now()->toIso8601String();

            $fixture->forceFill(['external_payload' => $payload])->save();
            $updated++;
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
