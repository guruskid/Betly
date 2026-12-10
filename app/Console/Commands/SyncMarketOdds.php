<?php

namespace App\Console\Commands;

use App\Models\Fixture;
use App\Services\Bookmakers\Bet9jaBooker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('betly:sync-market-odds {--days=7 : Days ahead to enrich} {--limit=120 : Maximum fixtures per run}')]
#[Description('Attach current bookmaker odds to upcoming fixtures for live model features.')]
class SyncMarketOdds extends Command
{
    public function handle(Bet9jaBooker $booker): int
    {
        $days = max(1, min(30, (int) $this->option('days')));
        $limit = max(1, min(500, (int) $this->option('limit')));

        $fixtures = Fixture::query()
            ->upcoming()
            ->real()
            ->whereBetween('kickoff_at', [now(), now()->addDays($days)])
            ->with(['league', 'homeTeam', 'awayTeam'])
            ->orderBy('kickoff_at')
            ->limit($limit)
            ->get();

        $updated = 0;
        $missing = 0;

        foreach ($fixtures as $fixture) {
            try {
                $odds = $booker->marketOddsFor($fixture);
            } catch (Throwable $exception) {
                report($exception);
                $missing++;

                continue;
            }

            if ($odds === null) {
                $missing++;

                continue;
            }

            $payload = $fixture->external_payload ?? [];
            $payload['odds'] = $odds;
            $payload['odds_source'] = 'bet9ja';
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
}
