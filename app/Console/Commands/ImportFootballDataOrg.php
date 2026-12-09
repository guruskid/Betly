<?php

namespace App\Console\Commands;

use App\Services\Football\FootballDataOrgImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

#[Signature('football:import-football-data-org {--competitions=PL,ELC,PD,SA,BL1,FL1,DED,PPL,CL : Free-tier competition codes} {--season=2026 : Season start year} {--predict : Generate predictions after import} {--limit=400 : Prediction limit when --predict is used}')]
#[Description('Import free fixtures and results from football-data.org (Champions League included).')]
class ImportFootballDataOrg extends Command
{
    public function handle(FootballDataOrgImporter $importer): int
    {
        $key = (string) config('football.data_org_key');
        $baseUrl = rtrim((string) config('football.data_org_base_url', 'https://api.football-data.org/v4'), '/');

        if (blank($key)) {
            $this->error('FOOTBALL_DATA_ORG_KEY is empty. Get a free token at https://www.football-data.org/client/register');

            return self::FAILURE;
        }

        $season = (int) $this->option('season');
        $competitions = array_filter(array_map('trim', explode(',', (string) $this->option('competitions'))));

        $rows = [];
        $created = 0;

        foreach (array_values($competitions) as $index => $competition) {
            $competition = strtoupper($competition);

            try {
                $response = Http::withHeaders(['X-Auth-Token' => $key])
                    ->connectTimeout(10)
                    ->timeout(30)
                    ->get($baseUrl."/competitions/{$competition}/matches", ['season' => $season]);

                if (! $response->successful()) {
                    $this->warn("{$competition}: HTTP {$response->status()}");

                    continue;
                }

                $result = $importer->import($response->body(), $competition, $season);
                $rows[] = [
                    $result['league'],
                    $result['season'],
                    $result['created'],
                    $result['updated'],
                    $result['scheduled'],
                    $result['finished'],
                    $result['skipped'],
                ];
                $created += $result['created'];
            } catch (Throwable $exception) {
                $this->warn("{$competition}: ".$exception->getMessage());
            }

            if ($index < count($competitions) - 1) {
                sleep(6);
            }
        }

        $this->table(['League', 'Season', 'Created', 'Updated', 'Upcoming', 'Finished', 'Skipped'], $rows);

        if ($rows === []) {
            $this->error('No football-data.org data was imported. Check the token and competition codes.');

            return self::FAILURE;
        }

        $this->info("Imported {$created} new fixtures from football-data.org.");

        if ($this->option('predict')) {
            return $this->call('betly:generate-predictions', [
                '--limit' => (int) $this->option('limit'),
            ]);
        }

        $this->info('Run `php artisan betly:generate-predictions` to add model predictions.');

        return self::SUCCESS;
    }
}
