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

class TrainModelCandidatesJob implements ShouldQueue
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
            'logs' => "Building leakage-safe historical dataset for {$job->sport}...\n",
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
                'notes' => $options['notes'] ?? ($dataset['demo'] ? 'demo dataset' : 'provider dataset'),
                'calibration_method' => $options['calibration_method'] ?? 'auto',
                'min_eval_samples' => isset($options['min_eval_samples']) ? (int) $options['min_eval_samples'] : null,
            ];
            if (! empty($options['hyperparameters']) && is_array($options['hyperparameters'])) {
                $payload['hyperparameters'] = $options['hyperparameters'];
            }

            $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            unset($dataset, $payload);
            $result = $client->trainCandidatesEncoded($json);
            unset($json);

            $job->update([
                'samples' => $samples,
                'status' => MlTrainingJob::STATUS_COMPLETED,
                'result' => $result,
                'logs' => ($job->logs ?? '')."Trained {$result['trained']} candidate(s); errors: ".count($result['errors'] ?? []).".\n",
                'finished_at' => now(),
            ]);

            $registry->syncAll();
        } catch (Throwable $exception) {
            Log::error('Model candidate training job failed', [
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
