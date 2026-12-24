<?php

namespace App\Console\Commands;

use App\Services\Bookmakers\PredictionMatcher;
use App\Services\MultiSport\MultiSportFixtureImporter;
use App\Services\MultiSport\SportyBetFootballClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('betly:import-sportybet-football {--timeline=24 : Hours ahead to scan}')]
#[Description('Import football fixtures listed by SportyBet that are missing from the local provider feeds.')]
class ImportSportyBetFootball extends Command
{
    public function handle(SportyBetFootballClient $client, MultiSportFixtureImporter $importer, PredictionMatcher $matcher): int
    {
        $rows = $client->upcomingEvents((int) $this->option('timeline'));
        $missing = [];

        foreach ($rows as $row) {
            $existing = $matcher->fixtureFor([
                'home' => (string) ($row['home']['name'] ?? ''),
                'away' => (string) ($row['away']['name'] ?? ''),
            ]);

            if ($existing !== null) {
                continue;
            }

            $missing[] = $row;
        }

        $result = $importer->importRows($missing);

        $this->table(
            ['Feed rows', 'Missing', 'Created', 'Updated', 'Skipped'],
            [[count($rows), count($missing), $result['created'], $result['updated'], $result['skipped']]],
        );

        return self::SUCCESS;
    }
}
