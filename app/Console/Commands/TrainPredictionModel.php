<?php

namespace App\Console\Commands;

use App\Services\Prediction\PredictionService;
use App\Services\Prediction\TrainingDatasetBuilder;
use App\Support\SportCatalog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('betly:train-ai {--real-only : Exclude the bundled demo fixtures} {--since= : Only use matches since YYYY-MM-DD} {--sport=football : Sport key, or all enabled sports}')]
#[Description('Build a leakage-safe historical dataset and retrain the Python model.')]
class TrainPredictionModel extends Command
{
    public function handle(TrainingDatasetBuilder $datasetBuilder, PredictionService $predictions): int
    {
        @set_time_limit(0);

        $requested = strtolower(trim((string) $this->option('sport'))) ?: 'football';
        $sports = $requested === 'all'
            ? SportCatalog::keys()
            : array_values(array_filter(array_map('trim', explode(',', $requested))));

        $rows = [];
        $errors = [];
        $trained = 0;

        foreach ($sports as $sport) {
            $this->info("Building {$sport} historical training dataset from finished fixtures...");
            $dataset = $datasetBuilder->build(
                ! $this->option('real-only'),
                $this->option('since') ? (string) $this->option('since') : null,
                $sport,
            );
            $count = count($dataset['matches']);

            if ($count < 20) {
                $message = "Only {$count} historical matches are available for {$sport}. At least 20 are required.";
                Log::warning('AI model training skipped: not enough historical matches', ['sport' => $sport, 'samples' => $count]);
                $this->warn($message);
                $errors[] = [$sport, $message];

                continue;
            }

            $this->info("Posting {$count} {$sport} matches to the AI engine...");

            try {
                $json = json_encode(
                    [
                        'sport' => $sport,
                        'matches' => $dataset['matches'],
                        'notes' => $dataset['demo'] ? 'demo dataset' : 'provider dataset',
                    ],
                    JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
                );

                unset($dataset);

                $result = $predictions->trainEncoded($json);
                unset($json);
                $trained++;
            } catch (Throwable $exception) {
                Log::error('AI model training failed', ['sport' => $sport, 'error' => $exception->getMessage()]);
                $errors[] = [$sport, $exception->getMessage()];

                continue;
            }

            $rows[] = [
                $sport,
                $result['samples'] ?? $count,
                $result['version'] ?? 'unknown',
                $result['metrics']['outcome_accuracy'] ?? 'n/a',
                $result['metrics']['outcome_log_loss'] ?? 'n/a',
                $result['metrics']['baseline_log_loss'] ?? ($result['metrics']['poisson_log_loss'] ?? 'n/a'),
                $result['metrics']['ml_active'] ?? 'n/a',
            ];

            Log::info('AI model trained', [
                'sport' => $sport,
                'samples' => $result['samples'] ?? $count,
                'version' => $result['version'] ?? null,
                'metrics' => $result['metrics'] ?? [],
            ]);
        }

        if ($rows !== []) {
            $this->table(
                ['Sport', 'Samples', 'Version', 'Outcome accuracy', 'Outcome log loss', 'Baseline log loss', 'ML active'],
                $rows,
            );
        }

        foreach ($errors as [$sport, $message]) {
            $this->warn("{$sport}: {$message}");
        }

        if ($trained === 0) {
            $this->error('No sport model was trained.');

            return self::FAILURE;
        }

        $this->info("Trained {$trained} sport model(s).");

        return self::SUCCESS;
    }
}
