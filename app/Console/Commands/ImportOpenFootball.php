<?php

namespace App\Console\Commands;

use App\Services\Football\OpenFootballImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

#[Signature('football:import-openfootball {--season=2026-27 : OpenFootball season folder} {--leagues=en.1,en.2,es.1,it.1,de.1,fr.1,nl.1,pt.1 : Comma-separated competition files} {--predict : Generate predictions after import} {--limit=250 : Prediction limit when --predict is used}')]
#[Description('Import free results and upcoming fixtures from OpenFootball JSON files.')]
class ImportOpenFootball extends Command
{
    public function handle(OpenFootballImporter $importer): int
    {
        $seasonFolder = trim((string) $this->option('season'));
        $season = (int) substr($seasonFolder, 0, 4);
        $competitions = array_filter(array_map('trim', explode(',', (string) $this->option('leagues'))));

        $rows = [];
        $scheduled = 0;
        $finished = 0;

        foreach ($competitions as $competition) {
            $url = "https://raw.githubusercontent.com/openfootball/football.json/master/{$seasonFolder}/{$competition}.json";

            try {
                $json = Http::timeout(60)->get($url)->throw()->body();
                $result = $importer->import($json, $competition, $season);
                $rows[] = [
                    $result['league'],
                    $result['season'],
                    $result['scheduled'],
                    $result['finished'],
                    $result['updated'],
                    $result['skipped'],
                ];
                $scheduled += $result['scheduled'];
                $finished += $result['finished'];
            } catch (Throwable $exception) {
                $this->warn("{$competition}: ".$exception->getMessage());
            }
        }

        $this->table(['League', 'Season', 'Upcoming', 'Finished', 'Updated', 'Skipped'], $rows);

        if ($rows === []) {
            $this->error('No OpenFootball data was imported.');

            return self::FAILURE;
        }

        $this->info("Imported {$scheduled} upcoming fixtures and {$finished} results.");

        if ($this->option('predict')) {
            return $this->call('betly:generate-predictions', [
                '--limit' => (int) $this->option('limit'),
            ]);
        }

        $this->info('Run `php artisan betly:generate-predictions` to create model predictions for the upcoming fixtures.');

        return self::SUCCESS;
    }
}
