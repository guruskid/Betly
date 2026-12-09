<?php

namespace App\Console\Commands;

use App\Services\Football\EspnImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

#[Signature('football:import-espn {--leagues=uefa.europa,uefa.europa.conf : ESPN league slugs} {--from= : Start date YYYY-MM-DD, defaults to today} {--days=10 : Number of days to scan} {--season=2026 : Season start year} {--predict : Generate predictions after import} {--limit=400 : Prediction limit when --predict is used}')]
#[Description('Import free, keyless fixtures/results from ESPN for Europa and Conference League.')]
class ImportEspn extends Command
{
    public function handle(EspnImporter $importer): int
    {
        $baseUrl = 'https://site.api.espn.com/apis/site/v2/sports/soccer';
        $leagues = array_filter(array_map('trim', explode(',', (string) $this->option('leagues'))));
        $season = (int) $this->option('season');
        $start = $this->option('from')
            ? Carbon::parse((string) $this->option('from'))
            : now();
        $days = max(1, (int) $this->option('days'));

        $rows = [];
        $created = 0;
        $requests = 0;

        foreach ($leagues as $league) {
            $leagueCreated = 0;
            $leagueUpdated = 0;
            $leagueScheduled = 0;
            $leagueFinished = 0;
            $leagueSkipped = 0;
            $leagueName = $league;

            for ($offset = 0; $offset < $days; $offset++) {
                $date = $start->copy()->addDays($offset)->format('Ymd');

                try {
                    $response = Http::withHeaders(['Accept' => 'application/json'])
                        ->connectTimeout(8)
                        ->timeout(20)
                        ->get($baseUrl."/{$league}/scoreboard", ['dates' => $date]);

                    $requests++;

                    if (! $response->successful()) {
                        continue;
                    }

                    $result = $importer->import($response->body(), $league, $season);
                    $leagueName = $result['league'];
                    $leagueCreated += $result['created'];
                    $leagueUpdated += $result['updated'];
                    $leagueScheduled += $result['scheduled'];
                    $leagueFinished += $result['finished'];
                    $leagueSkipped += $result['skipped'];
                } catch (Throwable $exception) {
                    $this->warn("{$league} {$date}: ".$exception->getMessage());
                }

                usleep(250000);
            }

            if ($leagueCreated > 0 || $leagueUpdated > 0) {
                $rows[] = [$leagueName, $leagueCreated, $leagueUpdated, $leagueScheduled, $leagueFinished, $leagueSkipped];
                $created += $leagueCreated;
            }
        }

        $this->table(['League', 'Created', 'Updated', 'Upcoming', 'Finished', 'Skipped'], $rows);

        if ($rows === []) {
            $this->error('No ESPN fixtures were imported for the selected window.');

            return self::FAILURE;
        }

        $this->info("Scanned {$requests} ESPN requests. Imported {$created} new fixtures.");

        if ($this->option('predict')) {
            return $this->call('betly:generate-predictions', [
                '--limit' => (int) $this->option('limit'),
            ]);
        }

        $this->info('Run `php artisan betly:generate-predictions` to add model predictions.');

        return self::SUCCESS;
    }
}
