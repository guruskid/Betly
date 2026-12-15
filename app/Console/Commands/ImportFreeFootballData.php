<?php

namespace App\Console\Commands;

use App\Services\Football\FootballCsvImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

#[Signature('football:import-free {--season= : Season start year, e.g. 2024 for 2024/25 (defaults to the current season)} {--leagues=E0,SP1,I1,D1,F1 : Comma-separated Football-Data division codes} {--train : Retrain the model on real data after import}')]
#[Description('Import free historical results from Football-Data.co.uk for several leagues.')]
class ImportFreeFootballData extends Command
{
    public function handle(FootballCsvImporter $importer): int
    {
        $year = now()->year;

        $season = $this->option('season') !== null && $this->option('season') !== ''
            ? (int) $this->option('season')
            : (now()->month >= 7 ? $year : $year - 1);
        $code = substr((string) $season, -2).substr((string) ($season + 1), -2);
        $divisions = array_filter(array_map('trim', explode(',', (string) $this->option('leagues'))));

        $rows = [];
        $imported = 0;

        foreach ($divisions as $division) {
            $division = strtoupper($division);
            $url = "https://www.football-data.co.uk/mmz4281/{$code}/{$division}.csv";

            try {
                $csv = Http::timeout(60)->get($url)->throw()->body();
                $result = $importer->import($csv, $division, $season);
                $rows[] = [$result['league'], $result['season'], $result['imported'], $result['updated'], $result['skipped']];
                $imported += $result['imported'];
            } catch (Throwable $exception) {
                $this->warn("{$division}: ".$exception->getMessage());
            }
        }

        $this->table(['League', 'Season', 'Imported', 'Updated', 'Skipped'], $rows);

        if ($imported === 0) {
            $this->error('No matches were imported. Check the season code and league codes.');

            return self::FAILURE;
        }

        if ($this->option('train')) {
            return $this->call('betly:train-ai', ['--real-only' => true]);
        }

        $this->info('Run `php artisan betly:train-ai --real-only` to retrain on the real data.');

        return self::SUCCESS;
    }
}
