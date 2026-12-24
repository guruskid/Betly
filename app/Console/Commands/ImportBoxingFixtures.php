<?php

namespace App\Console\Commands;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Services\MultiSport\MultiSportFixtureImporter;
use App\Services\MultiSport\SportyBetBoxingClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('betly:import-boxing-fixtures {--odds-limit=30 : Maximum upcoming boxing events to refresh winner odds for} {--skip-odds : Only import fixtures without fetching event odds}')]
#[Description('Import upcoming boxing events from SportyBet so the Analyzer can resolve them.')]
class ImportBoxingFixtures extends Command
{
    public function handle(SportyBetBoxingClient $client, MultiSportFixtureImporter $importer): int
    {
        $rows = $client->upcomingEvents(720);
        $result = $importer->importRows($rows);
        $oddsUpdated = 0;

        if (! (bool) $this->option('skip-odds')) {
            $limit = max(1, min(60, (int) $this->option('odds-limit')));
            $fixtures = Fixture::query()
                ->where('sport', 'boxing')
                ->where('status', FixtureStatus::Scheduled->value)
                ->where('kickoff_at', '>', now())
                ->orderBy('kickoff_at')
                ->limit($limit)
                ->get();

            foreach ($fixtures as $fixture) {
                $payload = $fixture->external_payload ?? [];
                $updatedAt = data_get($payload, 'boxing_odds_updated_at');

                if (isset($payload['odds']) && is_string($updatedAt)
                    && Carbon::parse($updatedAt)->isAfter(now()->subMinutes(20))) {
                    continue;
                }

                $eventId = (string) data_get($payload, 'event_id', '');
                $odds = $client->winnerOdds($eventId);

                if ($odds === null) {
                    continue;
                }

                $payload['odds'] = $odds;
                $payload['boxing_odds_updated_at'] = now()->toIso8601String();
                $fixture->forceFill(['external_payload' => $payload])->save();
                $oddsUpdated++;

                usleep(350_000);
            }
        }

        $this->table(
            ['Rows', 'Created', 'Updated', 'Skipped', 'Odds updated'],
            [[count($rows), $result['created'], $result['updated'], $result['skipped'], $oddsUpdated]],
        );

        return self::SUCCESS;
    }
}
