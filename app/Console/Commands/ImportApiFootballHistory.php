<?php

namespace App\Console\Commands;

use App\Services\Football\ApiFootballSupplementImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('betly:import-api-football {--leagues= : Comma separated API-Football league ids} {--from=2021 : First season start year} {--to=2026 : Last season start year} {--train : Retrain the model after import}')]
#[Description('Backfill historical API-Football results for the supplement competitions so the prediction model trains on them.')]
class ImportApiFootballHistory extends Command
{
    public function handle(ApiFootballSupplementImporter $importer): int
    {
        if (! $importer->isConfigured()) {
            $this->warn('API_FOOTBALL_KEY is not configured; skipping the API-Football history import.');

            return self::SUCCESS;
        }

        $from = (int) $this->option('from');
        $to = (int) $this->option('to');

        if ($from > $to) {
            $this->error('The --from season must be before --to.');

            return self::FAILURE;
        }

        $leagueIds = $this->leagueIds($importer);
        $labels = (array) config('football.api_football_leagues', []);
        $rows = [];
        $created = $updated = $skipped = 0;

        foreach ($leagueIds as $leagueId) {
            $label = $labels[$leagueId]['name'] ?? ('League '.$leagueId);

            for ($season = $from; $season <= $to; $season++) {
                $result = $importer->importLeagueSeason($leagueId, $season);

                if ($result['created'] === 0 && $result['updated'] === 0 && $result['skipped'] === 0) {
                    $this->line("{$label} {$season}: no fixtures published");

                    continue;
                }

                $rows[] = [
                    $label,
                    $season,
                    $result['created'],
                    $result['updated'],
                    $result['finished'],
                    $result['skipped'],
                ];

                $created += $result['created'];
                $updated += $result['updated'];
                $skipped += $result['skipped'];
            }
        }

        if ($rows === []) {
            $this->error('No historical fixtures were imported.');

            return self::FAILURE;
        }

        $this->table(['League', 'Season', 'Created', 'Updated', 'Finished', 'Skipped'], $rows);
        $this->info("Imported {$created} and updated {$updated} fixtures ({$skipped} skipped).");

        if ($this->option('train')) {
            return $this->call('betly:train-ai', ['--real-only' => true]);
        }

        $this->info('Run `php artisan betly:train-ai --real-only` to retrain on the imported history.');

        return self::SUCCESS;
    }

    /**
     * @return array<int, int>
     */
    private function leagueIds(ApiFootballSupplementImporter $importer): array
    {
        $raw = trim((string) $this->option('leagues'));

        if ($raw === '') {
            return $importer->configuredLeagueIds();
        }

        return array_values(array_filter(
            array_map(fn (string $id): int => (int) trim($id), explode(',', $raw)),
            fn (int $id): bool => $id > 0,
        ));
    }
}
