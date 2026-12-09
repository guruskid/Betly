<?php

namespace App\Console\Commands;

use App\Services\Football\FootballCsvImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

#[Signature('football:import-training {--from=2018 : First season start year} {--to=2025 : Last season start year} {--divisions=E0,E1,E2,SC0,D1,D2,SP1,SP2,I1,I2,F1,F2,N1,B1,P1,T1,G1 : Football-Data division codes} {--sleep=150 : Milliseconds between downloads} {--train : Retrain the model after import}')]
#[Description('Bulk-import free historical results from Football-Data.co.uk for model training.')]
class ImportTrainingData extends Command
{
    public function handle(FootballCsvImporter $importer): int
    {
        $from = (int) $this->option('from');
        $to = (int) $this->option('to');
        $divisions = array_values(array_filter(array_map(
            fn (string $division): string => strtoupper(trim($division)),
            explode(',', (string) $this->option('divisions')),
        )));

        if ($from > $to || $divisions === []) {
            $this->error('Provide a valid season range and at least one division.');

            return self::FAILURE;
        }

        $rows = [];
        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $files = 0;

        for ($season = $from; $season <= $to; $season++) {
            $code = substr((string) $season, -2).substr((string) ($season + 1), -2);
            $seasonImported = 0;
            $seasonUpdated = 0;
            $seasonSkipped = 0;
            $seasonFiles = 0;

            foreach ($divisions as $division) {
                $url = "https://www.football-data.co.uk/mmz4281/{$code}/{$division}.csv";

                try {
                    $response = Http::connectTimeout(10)
                        ->timeout(60)
                        ->retry(3, 600, throw: false)
                        ->get($url);

                    if (! $response->successful()) {
                        $this->warn("{$season}/".($season + 1)." {$division}: HTTP ".$response->status());

                        continue;
                    }

                    $result = $importer->import($response->body(), $division, $season);

                    $seasonImported += $result['imported'];
                    $seasonUpdated += $result['updated'];
                    $seasonSkipped += $result['skipped'];
                    $seasonFiles++;
                } catch (Throwable $exception) {
                    $this->warn("{$season}/".($season + 1)." {$division}: ".$exception->getMessage());
                }

                usleep(max(0, (int) $this->option('sleep')) * 1000);
            }

            if ($seasonFiles > 0) {
                $rows[] = [$season.'/'.($season + 1), $seasonFiles, $seasonImported, $seasonUpdated, $seasonSkipped];
            }

            $imported += $seasonImported;
            $updated += $seasonUpdated;
            $skipped += $seasonSkipped;
            $files += $seasonFiles;

            $this->line("{$season}/".($season + 1).": {$seasonFiles} files, {$seasonImported} imported, {$seasonUpdated} updated.");
        }

        $this->table(['Season', 'Files', 'Imported', 'Updated', 'Skipped'], $rows);
        $this->info("Finished {$files} files: {$imported} imported, {$updated} updated, {$skipped} skipped.");

        if ($this->option('train')) {
            return $this->call('betly:train-ai', ['--real-only' => true]);
        }

        $this->info('Run `php artisan betly:train-ai --real-only` to retrain on the imported history.');

        return self::SUCCESS;
    }
}
