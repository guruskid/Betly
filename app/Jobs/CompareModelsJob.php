<?php

namespace App\Jobs;

use App\Models\MlTrainingJob;
use App\Services\Intelligence\ModelRegistryService;
use App\Services\Prediction\PredictionEngineClient;
use App\Services\Prediction\TrainingDatasetBuilder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class CompareModelsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public readonly int $trainingJobId) {}

    public function handle(
        TrainingDatasetBuilder $datasets,
        PredictionEngineClient $client,
        ModelRegistryService $registry,
    ): void {
        $job = MlTrainingJob::find($this->trainingJobId);

        if (! $job || $job->status !== MlTrainingJob::STATUS_QUEUED) {
            return;
        }

        $job->update([
            'status' => MlTrainingJob::STATUS_RUNNING,
            'started_at' => now(),
            'logs' => "Building leakage-safe comparison dataset for {$job->sport}...\n",
        ]);

        try {
            $options = $job->options ?? [];
            $dataset = $datasets->build(
                (bool) ($options['include_demo'] ?? false),
                $options['since'] ?? null,
                $job->sport,
            );
            $samples = count($dataset['matches']);

            if ($samples < 20) {
                throw new RuntimeException("Only {$samples} historical matches are available for {$job->sport}. At least 20 are required.");
            }

            $payload = [
                'sport' => $job->sport,
                'market' => $job->market,
                'algorithms' => $job->algorithms ?: null,
                'matches' => $dataset['matches'],
                'folds' => (int) ($options['folds'] ?? 4),
                'calibration_method' => $options['calibration_method'] ?? 'auto',
            ];
            $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            unset($dataset, $payload);
            $response = $client->compareModelsEncoded($json);
            unset($json);
            $comparison = $response['comparison'] ?? [];

            if (is_array($comparison) && $comparison !== []) {
                $registry->syncComparison($comparison);
            }

            $job->update([
                'samples' => $samples,
                'status' => MlTrainingJob::STATUS_COMPLETED,
                'result' => $comparison,
                'logs' => ($job->logs ?? '').'Comparison complete: '.($comparison['best_algorithm'] ?? 'no algorithm')." ranked first.\n",
                'finished_at' => now(),
            ]);
        } catch (Throwable $exception) {
            Log::error('Model comparison job failed', [
                'training_job_id' => $job->id,
                'sport' => $job->sport,
                'market' => $job->market,
                'error' => $exception->getMessage(),
            ]);

            $job->update([
                'status' => MlTrainingJob::STATUS_FAILED,
                'error' => $exception->getMessage(),
                'logs' => ($job->logs ?? '')."FAILED: {$exception->getMessage()}\n",
                'finished_at' => now(),
            ]);
        }
    }
}
