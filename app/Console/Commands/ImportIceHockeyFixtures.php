<?php

namespace App\Console\Commands;

use App\Services\MultiSport\MultiSportFixtureImporter;
use App\Services\MultiSport\SportyBetIceHockeyClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('betly:import-ice-hockey-fixtures {--timeline=168 : Hours ahead to import} {--event=* : Extra SportyBet event ids to import directly}')]
#[Description('Import upcoming ice-hockey fixtures from SportyBet, including KHL, VHL, MHL and WHL.')]
class ImportIceHockeyFixtures extends Command
{
    public function handle(SportyBetIceHockeyClient $client, MultiSportFixtureImporter $importer): int
    {
        $rows = $client->upcomingEvents((int) $this->option('timeline'));

        foreach ((array) $this->option('event') as $eventId) {
            $row = $client->eventRow((string) $eventId);

            if ($row !== null) {
                $rows[] = $row;
            }
        }

        $result = $importer->importRows($rows);

        $this->table(
            ['Rows', 'Created', 'Updated', 'Skipped'],
            [[count($rows), $result['created'], $result['updated'], $result['skipped']]],
        );

        return self::SUCCESS;
    }
}
