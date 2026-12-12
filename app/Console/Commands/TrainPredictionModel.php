<?php

namespace App\Console\Commands;

use App\Services\Prediction\PredictionService;
use App\Services\Prediction\TrainingDatasetBuilder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('betly:train-ai {--real-only : Exclude the bundled demo fixtures} {--since= : Only use matches since YYYY-MM-DD}')]
#[Description('Build a leakage-safe historical dataset and retrain the Python model.')]
class TrainPredictionModel extends Command
{
    public function handle(TrainingDatasetBuilder $datasetBuilder, PredictionService $predictions): int
    {
        @set_time_limit(0);

        $this->info('Building historical training dataset from finished fixtures...');
        $dataset = $datasetBuilder->build(
            ! $this->option('real-only'),
            $this->option('since') ? (string) $this->option('since') : null,
        );
        $count = count($dataset['matches']);

        if ($count < 20) {
            Log::warning('AI model training skipped: not enough historical matches', ['samples' => $count]);
            $this->error("Only {$count} historical matches are available. At least 20 are required.");

            return self::FAILURE;
        }

        $this->info("Posting {$count} matches to the AI engine...");

        try {
            $json = json_encode(
                [
                    'matches' => $dataset['matches'],
                    'notes' => $dataset['demo'] ? 'demo dataset' : 'provider dataset',
                ],
                JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
            );

            // The dataset array is the largest object in the process. Drop it
            // before the HTTP request so large imports fit under the CLI
            // memory limit instead of exhausting it during JSON encoding.
            unset($dataset);

            $result = $predictions->trainEncoded($json);

            unset($json);
        } catch (Throwable $exception) {
            Log::error('AI model training failed', ['error' => $exception->getMessage()]);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Samples', 'Version', 'Outcome accuracy', 'ML log loss', 'Poisson log loss', 'ML Brier', 'Goal MAE'],
            [[
                $result['samples'] ?? $count,
                $result['version'] ?? 'unknown',
                $result['metrics']['outcome_accuracy'] ?? 'n/a',
                $result['metrics']['outcome_log_loss'] ?? 'n/a',
                $result['metrics']['poisson_log_loss'] ?? 'n/a',
                $result['metrics']['brier_score'] ?? 'n/a',
                $result['metrics']['goals_mae'] ?? 'n/a',
            ]],
        );

        Log::info('AI model trained', [
            'samples' => $result['samples'] ?? $count,
            'version' => $result['version'] ?? null,
            'metrics' => $result['metrics'] ?? [],
        ]);

        $this->info($result['message'] ?? 'Model training completed.');

        return self::SUCCESS;
    }
}
