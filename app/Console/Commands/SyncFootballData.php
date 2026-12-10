<?php

namespace App\Console\Commands;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Services\Football\FootballDataService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('betly:sync-football {--details : Also refresh statistics, injuries and odds for recent fixtures}')]
#[Description('Sync fixtures, live scores, results and optional match detail from the football data provider.')]
class SyncFootballData extends Command
{
    public function handle(FootballDataService $football): int
    {
        if (! $football->isConfigured()) {
            $credential = match (config('football.provider')) {
                'api-football' => 'API_FOOTBALL_KEY',
                'sportapi' => 'SPORTAPI_KEY',
                'thesportsdb' => 'THESPORTSDB_API_KEY',
                default => 'FOOTBALL_DATA_ORG_KEY',
            };

            $this->warn('No football API key configured. The application is running on the bundled demo dataset.');
            $this->line("Set {$credential} in .env to enable live syncing.");

            return self::SUCCESS;
        }

        try {
            $upcoming = $football->syncFixtures(1, 7);
            $live = $football->syncLiveFixtures();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Scope', 'Created', 'Updated'],
            [
                ['Upcoming / recent', $upcoming['fixtures'], $upcoming['updated']],
                ['Live', $live['fixtures'], $live['updated']],
            ],
        );

        if ($this->option('details')) {
            $this->info('Refreshing recent match statistics, injuries and odds...');
            Fixture::query()
                ->whereIn('status', [FixtureStatus::Finished->value, FixtureStatus::Live->value])
                ->where('kickoff_at', '>=', now()->subDays(3))
                ->with(['homeTeam', 'awayTeam'])
                ->chunkById(50, function ($fixtures) use ($football): void {
                    foreach ($fixtures as $fixture) {
                        $football->syncFixtureDetails($fixture);
                    }
                });
        }

        $this->info('Football data sync complete.');

        return self::SUCCESS;
    }
}
