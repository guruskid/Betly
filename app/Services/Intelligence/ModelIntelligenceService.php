<?php

namespace App\Services\Intelligence;

use App\Enums\PredictionStatus;
use App\Jobs\CompareModelsJob;
use App\Jobs\CreateModelEnsembleJob;
use App\Jobs\TrainModelCandidatesJob;
use App\Models\MlDeployment;
use App\Models\MlEnsemble;
use App\Models\MlModel;
use App\Models\MlModelComparison;
use App\Models\MlMonitoringSnapshot;
use App\Models\MlTrainingJob;
use App\Models\PredictionHistory;
use App\Models\User;
use App\Services\Prediction\PredictionEngineClient;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

class ModelIntelligenceService
{
    public function __construct(
        private readonly PredictionEngineClient $client,
        private readonly ModelRegistryService $registry,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function dashboard(?string $sport = null, ?string $market = null, ?string $status = null): array
    {
        $statusCounts = MlModel::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn (mixed $value): int => (int) $value)
            ->all();

        $overview = [
            'total_models' => array_sum($statusCounts),
            'models_training' => (int) ($statusCounts[MlModel::STATUS_TRAINING] ?? 0),
            'production_models' => (int) ($statusCounts[MlModel::STATUS_PRODUCTION] ?? 0),
            'champion_models' => MlModel::query()->where('is_champion', true)->count(),
            'challenger_models' => (int) ($statusCounts[MlModel::STATUS_CHALLENGER] ?? 0),
            'failed_models' => (int) ($statusCounts[MlModel::STATUS_FAILED] ?? 0),
            'deprecated_models' => (int) ($statusCounts[MlModel::STATUS_DEPRECATED] ?? 0),
            'status_counts' => $statusCounts,
        ];

        $models = MlModel::query()
            ->forSport($sport)
            ->forMarket($market)
            ->when(filled($status), fn ($query) => $query->where('status', $status))
            ->orderByRaw('CASE WHEN status = ? THEN 0 WHEN status = ? THEN 1 ELSE 2 END', [MlModel::STATUS_PRODUCTION, MlModel::STATUS_CHALLENGER])
            ->orderByDesc('updated_at')
            ->limit(200)
            ->get();

        $monitoringSnapshots = MlMonitoringSnapshot::query()
            ->when(filled($sport), fn ($query) => $query->where('sport', $sport))
            ->when(filled($market), fn ($query) => $query->where('market', $market))
            ->orderByDesc('captured_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->unique('model_id')
            ->values();

        return [
            'overview' => $overview,
            'models' => $models,
            'comparisons' => MlModelComparison::query()->orderByDesc('generated_at')->orderByDesc('id')->limit(25)->get(),
            'ensembles' => MlEnsemble::query()->orderByDesc('updated_at')->limit(25)->get(),
            'deployments' => MlDeployment::query()->orderByDesc('decided_at')->orderByDesc('id')->limit(75)->get(),
            'trainingJobs' => MlTrainingJob::query()->orderByDesc('id')->limit(40)->get(),
            'monitoring' => $monitoringSnapshots,
            'catalog' => $this->registry->catalog(),
            'filters' => ['sport' => $sport, 'market' => $market, 'status' => $status],
        ];
    }

    /**
     * @return array{models: int, comparisons: int, deployments: int, ensembles: int, errors: array<int, string>}
     */
    public function syncAll(): array
    {
        return $this->registry->syncAll();
    }

    /**
     * @return array{snapshots: int, feedback_models: int, errors: array<int, string>}
     */
    public function syncMonitoring(): array
    {
        $result = ['snapshots' => 0, 'feedback_models' => 0, 'errors' => []];

        try {
            $report = $this->client->monitor();
            $result['snapshots'] = $this->registry->syncMonitoringReport($report);
        } catch (Throwable $exception) {
            $result['errors'][] = 'Monitoring sync: '.$exception->getMessage();
            Log::warning('Model monitoring sync failed', ['error' => $exception->getMessage()]);
        }

        foreach (MlModel::query()->where('status', MlModel::STATUS_PRODUCTION)->get() as $model) {
            $row = $this->liveFeedback($model);

            if ($row === null || $row['samples'] < 1) {
                continue;
            }

            try {
                $this->client->feedback($model->model_id, [$row]);
                $result['feedback_models']++;
            } catch (Throwable $exception) {
                $result['errors'][] = "Feedback {$model->model_id}: ".$exception->getMessage();
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function dispatchCandidates(array $data, ?User $actor = null): MlTrainingJob
    {
        $job = MlTrainingJob::create([
            'requested_by' => $actor?->id,
            'job_type' => 'candidates',
            'sport' => (string) $data['sport'],
            'market' => (string) ($data['market'] ?? 'match_result'),
            'algorithms' => array_values((array) ($data['algorithms'] ?? [])),
            'options' => array_filter([
                'notes' => $data['notes'] ?? null,
                'include_demo' => (bool) ($data['include_demo'] ?? false),
                'since' => $data['since'] ?? null,
                'calibration_method' => $data['calibration_method'] ?? 'auto',
                'min_eval_samples' => $data['min_eval_samples'] ?? null,
                'hyperparameters' => $data['hyperparameters'] ?? null,
            ], fn (mixed $value): bool => $value !== null),
            'status' => MlTrainingJob::STATUS_QUEUED,
        ]);

        TrainModelCandidatesJob::dispatch($job->id);

        return $job->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function dispatchComparison(array $data, ?User $actor = null): MlTrainingJob
    {
        $job = MlTrainingJob::create([
            'requested_by' => $actor?->id,
            'job_type' => 'comparison',
            'sport' => (string) $data['sport'],
            'market' => (string) ($data['market'] ?? 'match_result'),
            'algorithms' => array_values((array) ($data['algorithms'] ?? [])),
            'options' => array_filter([
                'include_demo' => (bool) ($data['include_demo'] ?? false),
                'since' => $data['since'] ?? null,
                'folds' => (int) ($data['folds'] ?? 4),
                'calibration_method' => $data['calibration_method'] ?? 'auto',
            ], fn (mixed $value): bool => $value !== null),
            'status' => MlTrainingJob::STATUS_QUEUED,
        ]);

        CompareModelsJob::dispatch($job->id);

        return $job->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function dispatchEnsemble(array $data, ?User $actor = null): MlTrainingJob
    {
        $job = MlTrainingJob::create([
            'requested_by' => $actor?->id,
            'job_type' => 'ensemble',
            'sport' => (string) $data['sport'],
            'market' => (string) ($data['market'] ?? 'match_result'),
            'algorithms' => [],
            'options' => array_filter([
                'name' => (string) ($data['name'] ?? 'Model ensemble'),
                'method' => (string) ($data['method'] ?? 'weighted_probability_average'),
                'member_ids' => array_values((array) ($data['member_ids'] ?? [])),
                'min_eval_samples' => $data['min_eval_samples'] ?? null,
                'include_demo' => (bool) ($data['include_demo'] ?? false),
                'since' => $data['since'] ?? null,
            ], fn (mixed $value): bool => $value !== null),
            'status' => MlTrainingJob::STATUS_QUEUED,
        ]);

        CreateModelEnsembleJob::dispatch($job->id);

        return $job->fresh();
    }

    public function cancelJob(MlTrainingJob $job): MlTrainingJob
    {
        if (in_array($job->status, [MlTrainingJob::STATUS_COMPLETED, MlTrainingJob::STATUS_FAILED], true)) {
            throw new \DomainException('This training job has already finished.');
        }

        $job->update([
            'status' => MlTrainingJob::STATUS_FAILED,
            'error' => 'Cancelled by administrator.',
            'logs' => ($job->logs ?? '')."Cancelled by administrator.\n",
            'finished_at' => now(),
        ]);

        return $job->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    public function promote(MlModel $model, User $actor, ?string $reason = null): array
    {
        $response = $this->client->promoteModel($model->model_id, $actor->email ?: $actor->name, $reason);

        if (isset($response['model']) && is_array($response['model'])) {
            $this->registry->syncModel($response['model']);
        }
        $this->syncDeployments();

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    public function reject(MlModel $model, User $actor, ?string $reason = null): array
    {
        $response = $this->client->rejectModel($model->model_id, $actor->email ?: $actor->name, $reason);

        if (isset($response['model']) && is_array($response['model'])) {
            $this->registry->syncModel($response['model']);
        }
        $this->syncDeployments();

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    public function rollback(string $sport, string $market, User $actor, ?string $reason = null, ?string $targetModelId = null): array
    {
        $response = $this->client->rollbackModel($sport, $market, $actor->email ?: $actor->name, $reason, $targetModelId);

        if (isset($response['model']) && is_array($response['model'])) {
            $this->registry->syncModel($response['model']);
        }
        $this->syncDeployments();

        return $response;
    }

    private function syncDeployments(): void
    {
        try {
            $deployments = $this->client->deployments(200);
            foreach (($deployments['deployments'] ?? []) as $deployment) {
                if (is_array($deployment)) {
                    $this->registry->syncDeployment($deployment);
                }
            }
        } catch (Throwable $exception) {
            Log::warning('Deployment history sync failed', ['error' => $exception->getMessage()]);
        }
    }

    /**
     * Settled live performance for a production model from PredictionHistory.
     *
     * @return array<string, mixed>|null
     */
    public function liveFeedback(MlModel $model): ?array
    {
        $query = PredictionHistory::query()
            ->whereIn('status', ['won', 'lost'])
            ->whereNotNull('prediction_id')
            ->whereHas('prediction', function ($predictionQuery) use ($model): void {
                $predictionQuery->whereHas('fixture', fn ($fixtureQuery) => $fixtureQuery->where('sport', $model->sport));

                if ($model->model_type === 'legacy_bundle') {
                    $predictionQuery->where('model_version', $model->version);
                } else {
                    $predictionQuery->where('model_version', 'like', '%'.$model->model_id.'%');
                }
            });

        $rows = $query->get(['prediction_id', 'probability', 'status', 'settled_at']);

        if ($rows->isEmpty()) {
            return null;
        }

        $samples = $rows->count();
        $wins = 0;
        $logLoss = 0.0;
        $brier = 0.0;
        $bins = array_fill(0, 10, ['count' => 0, 'confidence' => 0.0, 'correct' => 0.0]);
        $latestSettlement = null;

        foreach ($rows as $row) {
            $probability = min(0.99, max(0.01, (float) $row->probability / 100.0));
            $won = $row->status instanceof PredictionStatus ? $row->status === PredictionStatus::Won : $row->status === 'won';
            $outcome = $won ? 1.0 : 0.0;
            $wins += $outcome > 0 ? 1 : 0;
            $logLoss += -($outcome * log($probability) + (1 - $outcome) * log(1 - $probability));
            $brier += ($probability - $outcome) ** 2;
            $bin = min(9, (int) floor($probability * 10));
            $bins[$bin]['count']++;
            $bins[$bin]['confidence'] += $probability;
            $bins[$bin]['correct'] += $outcome;

            if ($row->settled_at !== null && ($latestSettlement === null || $row->settled_at->gt($latestSettlement))) {
                $latestSettlement = $row->settled_at;
            }
        }

        $calibrationError = 0.0;
        foreach ($bins as $bin) {
            if ($bin['count'] === 0) {
                continue;
            }
            $avgConfidence = $bin['confidence'] / $bin['count'];
            $avgAccuracy = $bin['correct'] / $bin['count'];
            $calibrationError += ($bin['count'] / $samples) * abs($avgConfidence - $avgAccuracy);
        }

        return [
            'accuracy' => round($wins / $samples, 4),
            'log_loss' => round($logLoss / $samples, 4),
            'brier_score' => round($brier / $samples, 4),
            'calibration_error' => round($calibrationError, 4),
            'samples' => $samples,
            'settled_at' => $latestSettlement instanceof CarbonInterface ? $latestSettlement->toIso8601String() : null,
            'source' => 'prediction_history',
        ];
    }

    /**
     * @return Collection<int, MlModel>
     */
    public function productionModels(): Collection
    {
        return MlModel::query()->where('status', MlModel::STATUS_PRODUCTION)->get();
    }
}
