<?php

namespace App\Console\Commands;

use App\Services\MultiSport\MultiSportFixtureImporter;
use App\Services\MultiSport\SportyBetIceHockeyClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('betly:import-ice-hockey-history {--days=45 : Calendar days back to import, including today} {--start-date= : Optional first date (YYYY-MM-DD)} {--sleep=800 : Milliseconds between day requests} {--tournaments=268,1141,1159,35769 : Comma separated SportyBet tournament ids (blank for all)} {--event=* : Extra SportyBet event ids to import directly}')]
#[Description('Import finished ice-hockey results from SportyBet for model training and settlement.')]
class ImportIceHockeyHistory extends Command
{
    public function handle(SportyBetIceHockeyClient $client, MultiSportFixtureImporter $importer): int
    {
        @set_time_limit(0);

        $days = max(1, min(365, (int) $this->option('days')));
        $sleepMs = max(0, min(5000, (int) $this->option('sleep')));
        $today = Carbon::today('UTC');
        $startOption = trim((string) $this->option('start-date'));
        $start = $startOption !== '' && strtotime($startOption) !== false
            ? Carbon::parse($startOption, 'UTC')->startOfDay()
            : $today->copy()->subDays($days - 1);

        $tournamentOption = trim((string) $this->option('tournaments'));
        $allowedTournaments = $tournamentOption === ''
            ? []
            : array_values(array_filter(array_map(
                fn (string $id): string => preg_replace('/^sr:(?:simple_)?tournament:/', '', trim($id)) ?? trim($id),
                explode(',', $tournamentOption),
            ), fn (string $id): bool => $id !== ''));

        $rowsRead = $created = $updated = $skipped = 0;

        for ($date = $start->copy(); $date->lte($today); $date->addDay()) {
            $rows = $client->resultsForDate($date);

            foreach ($rows as $row) {
                $tournamentId = (string) ($row['raw']['tournament_id'] ?? '');
                $tournamentId = preg_replace('/^sr:(?:simple_)?tournament:/', '', $tournamentId) ?? $tournamentId;

                if ($allowedTournaments !== [] && ! in_array($tournamentId, $allowedTournaments, true)) {
                    continue;
                }

                $rowsRead++;
                $result = $importer->importRows([$row]);
                $created += $result['created'];
                $updated += $result['updated'];
                $skipped += $result['skipped'];
            }

            if ($sleepMs > 0) {
                usleep($sleepMs * 1000);
            }
        }

        $extraRows = [];

        foreach ((array) $this->option('event') as $eventId) {
            $row = $client->eventRow((string) $eventId);

            if ($row !== null) {
                $extraRows[] = $row;
            }
        }

        if ($extraRows !== []) {
            $rowsRead += count($extraRows);
            $result = $importer->importRows($extraRows);
            $created += $result['created'];
            $updated += $result['updated'];
            $skipped += $result['skipped'];
        }

        $this->table(
            ['Dates', 'Rows read', 'Created', 'Updated', 'Skipped'],
            [[$start->diffInDays($today) + 1, $rowsRead, $created, $updated, $skipped]],
        );

        return self::SUCCESS;
    }
}
