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

class CreateModelEnsembleJob implements ShouldQueue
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
            'logs' => "Evaluating ensemble candidates for {$job->sport}/{$job->market}...\n",
        ]);

        try {
            $options = $job->options ?? [];
            $memberIds = is_array($options['member_ids'] ?? null) ? $options['member_ids'] : [];

            if (count($memberIds) < 2) {
                throw new RuntimeException('An ensemble requires at least two member models.');
            }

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
                'name' => $options['name'] ?? 'Model ensemble',
                'method' => $options['method'] ?? 'weighted_probability_average',
                'member_ids' => $memberIds,
                'matches' => $dataset['matches'],
                'min_eval_samples' => isset($options['min_eval_samples']) ? (int) $options['min_eval_samples'] : null,
            ];
            $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            unset($dataset, $payload);
            $response = $client->createEnsembleEncoded($json);
            unset($json);
            $ensemble = $response['ensemble'] ?? [];

            if (is_array($ensemble) && $ensemble !== []) {
                $registry->syncModel($ensemble);
                $registry->syncEnsemble($ensemble);
            }

            $recommended = (bool) ($ensemble['promotion_recommendation']['recommended'] ?? false);
            $job->update([
                'samples' => $samples,
                'status' => MlTrainingJob::STATUS_COMPLETED,
                'result' => ['ensemble' => $ensemble],
                'logs' => ($job->logs ?? '').'Ensemble evaluated; promotion '.($recommended ? 'recommended.' : 'not recommended.')."\n",
                'finished_at' => now(),
            ]);
        } catch (Throwable $exception) {
            Log::error('Ensemble evaluation job failed', [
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
