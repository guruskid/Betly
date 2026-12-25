<?php

namespace App\Console\Commands;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Services\MultiSport\MultiSportFixtureImporter;
use App\Services\MultiSport\SportyBetDartsClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('betly:import-darts-fixtures {--odds-limit=30 : Maximum upcoming darts events to refresh checkout odds for} {--skip-odds : Only import fixtures without fetching event odds}')]
#[Description('Import upcoming darts fixtures and first-leg checkout odds from SportyBet.')]
class ImportDartsFixtures extends Command
{
    public function handle(SportyBetDartsClient $client, MultiSportFixtureImporter $importer): int
    {
        $rows = $client->upcomingEvents(720);
        $result = $importer->importRows($rows);
        $oddsUpdated = 0;

        if (! (bool) $this->option('skip-odds')) {
            $limit = max(1, min(60, (int) $this->option('odds-limit')));
            $fixtures = Fixture::query()
                ->where('sport', 'darts')
                ->where('status', FixtureStatus::Scheduled->value)
                ->where('kickoff_at', '>', now())
                ->orderBy('kickoff_at')
                ->limit($limit)
                ->get();

            foreach ($fixtures as $fixture) {
                $payload = $fixture->external_payload ?? [];
                $updatedAt = data_get($payload, 'darts_odds_updated_at');

                if (isset($payload['darts_odds'], $payload['odds']) && is_string($updatedAt)
                    && Carbon::parse($updatedAt)->isAfter(now()->subMinutes(20))) {
                    continue;
                }

                $eventId = (string) data_get($payload, 'event_id', '');
                $odds = $client->eventOdds($eventId);

                if ($odds === null) {
                    continue;
                }

                if (isset($odds['home'], $odds['away'])) {
                    $payload['odds'] = [
                        'source' => 'sportybet',
                        'home' => $odds['home'],
                        'away' => $odds['away'],
                    ];
                }

                if (isset($odds['checkout_total']) && is_array($odds['checkout_total'])) {
                    $payload['darts_odds'] = $odds['checkout_total'];
                }

                $payload['darts_odds_updated_at'] = now()->toIso8601String();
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
