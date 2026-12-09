<?php

namespace App\Console\Commands;

use App\Services\Football\FootballCsvImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

#[Signature('football:import-csv {source : URL or local path to a Football-Data.co.uk CSV} {--division=E0 : Football-Data division code} {--season=2024 : Season start year} {--train : Retrain the model on real data after import}')]
#[Description('Import free historical results from a Football-Data.co.uk CSV for model training.')]
class ImportFootballCsv extends Command
{
    public function handle(FootballCsvImporter $importer): int
    {
        $source = (string) $this->argument('source');

        try {
            $csv = Str::startsWith($source, ['http://', 'https://'])
                ? Http::timeout(60)->get($source)->throw()->body()
                : File::get($source);
        } catch (Throwable $exception) {
            $this->error('Could not read the CSV: '.$exception->getMessage());

            return self::FAILURE;
        }

        try {
            $result = $importer->import(
                $csv,
                (string) $this->option('division'),
                (int) $this->option('season'),
            );
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['League', 'Season', 'Imported', 'Updated', 'Skipped'],
            [[$result['league'], $result['season'], $result['imported'], $result['updated'], $result['skipped']]],
        );

        if ($this->option('train')) {
            return $this->call('betly:train-ai', ['--real-only' => true]);
        }

        $this->info('Run `php artisan betly:train-ai --real-only` to retrain on the real data.');

        return self::SUCCESS;
    }
}
