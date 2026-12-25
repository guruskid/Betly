<?php

namespace App\Console\Commands;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Services\MultiSport\MultiSportFixtureImporter;
use App\Services\MultiSport\SportyBetTennisClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('betly:import-tennis-fixtures {--odds-limit=40 : Maximum upcoming tennis events to refresh winner odds for} {--skip-odds : Only import fixtures without fetching event odds}')]
#[Description('Import upcoming tennis fixtures and match-winner odds from SportyBet.')]
class ImportTennisFixtures extends Command
{
    public function handle(SportyBetTennisClient $client, MultiSportFixtureImporter $importer): int
    {
        $rows = $client->upcomingEvents(504);
        $result = $importer->importRows($rows);
        $oddsUpdated = 0;

        if (! (bool) $this->option('skip-odds')) {
            $limit = max(1, min(100, (int) $this->option('odds-limit')));
            $fixtures = Fixture::query()
                ->where('sport', 'tennis')
                ->where('status', FixtureStatus::Scheduled->value)
                ->where('kickoff_at', '>', now())
                ->orderBy('kickoff_at')
                ->limit($limit)
                ->get();

            foreach ($fixtures as $fixture) {
                $payload = $fixture->external_payload ?? [];
                $updatedAt = data_get($payload, 'tennis_odds_updated_at');

                if (isset($payload['odds']) && is_string($updatedAt)
                    && Carbon::parse($updatedAt)->isAfter(now()->subMinutes(20))) {
                    continue;
                }

                $eventId = (string) data_get($payload, 'event_id', '');
                $odds = $client->eventOdds($eventId);

                if ($odds === null) {
                    continue;
                }

                $payload['odds'] = [
                    'source' => 'sportybet',
                    'home' => $odds['home'],
                    'away' => $odds['away'],
                ];
                $payload['tennis_odds_updated_at'] = now()->toIso8601String();
                $fixture->forceFill(['external_payload' => $payload])->save();
                $oddsUpdated++;

                usleep(500_000);
            }
        }

        $this->table(
            ['Rows', 'Created', 'Updated', 'Skipped', 'Odds updated'],
            [[count($rows), $result['created'], $result['updated'], $result['skipped'], $oddsUpdated]],
        );

        return self::SUCCESS;
    }
}
