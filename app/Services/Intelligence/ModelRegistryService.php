<?php

namespace App\Services\Intelligence;

use App\Models\MlDeployment;
use App\Models\MlEnsemble;
use App\Models\MlModel;
use App\Models\MlModelComparison;
use App\Models\MlMonitoringSnapshot;
use App\Models\SystemSetting;
use App\Services\Prediction\PredictionEngineClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class ModelRegistryService
{
    public function __construct(private readonly PredictionEngineClient $client) {}

    /**
     * Mirror the Python Model Registry, comparisons, ensembles and deployments.
     *
     * @return array{models: int, comparisons: int, deployments: int, ensembles: int, errors: array<int, string>}
     */
    public function syncAll(): array
    {
        $result = ['models' => 0, 'comparisons' => 0, 'deployments' => 0, 'ensembles' => 0, 'errors' => []];

        try {
            $overview = $this->client->intelligenceOverview();
            SystemSetting::put('ml.catalog', json_encode([
                'sports' => $overview['sports'] ?? [],
                'algorithms' => $overview['algorithms'] ?? [],
            ], JSON_THROW_ON_ERROR), 'json', 'ai');
        } catch (Throwable $exception) {
            $result['errors'][] = 'Catalog sync: '.$exception->getMessage();
            Log::warning('Model intelligence catalog sync failed', ['error' => $exception->getMessage()]);
        }

        try {
            $registry = $this->client->intelligenceRegistry();
            foreach (($registry['models'] ?? []) as $record) {
                if (is_array($record)) {
                    $this->syncModel($record);
                    if (($record['model_type'] ?? null) === 'ensemble') {
                        $this->syncEnsemble($record);
                        $result['ensembles']++;
                    }
                    $result['models']++;
                }
            }
        } catch (Throwable $exception) {
            $result['errors'][] = 'Registry sync: '.$exception->getMessage();
            Log::warning('Model registry sync failed', ['error' => $exception->getMessage()]);
        }

        try {
            $comparisons = $this->client->comparisons(50);
            foreach (($comparisons['comparisons'] ?? []) as $comparison) {
                if (is_array($comparison) && ! empty($comparison['id'])) {
                    $this->syncComparison($comparison);
                    $result['comparisons']++;
                }
            }
        } catch (Throwable $exception) {
            $result['errors'][] = 'Comparison sync: '.$exception->getMessage();
        }

        try {
            $deployments = $this->client->deployments(200);
            foreach (($deployments['deployments'] ?? []) as $deployment) {
                if (is_array($deployment)) {
                    $this->syncDeployment($deployment);
                    $result['deployments']++;
                }
            }
        } catch (Throwable $exception) {
            $result['errors'][] = 'Deployment sync: '.$exception->getMessage();
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $record
     */
    public function syncModel(array $record): ?MlModel
    {
        $modelId = (string) ($record['model_id'] ?? '');
        if ($modelId === '') {
            return null;
        }

        $metadata = is_array($record['metadata'] ?? null) ? $record['metadata'] : [];
        if (array_key_exists('dataset', $record)) {
            $metadata['dataset'] = $record['dataset'];
        }
        if (array_key_exists('residual_std', $record)) {
            $metadata['residual_std'] = $record['residual_std'];
        }

        return MlModel::updateOrCreate(
            ['model_id' => $modelId],
            [
                'algorithm' => (string) ($record['algorithm'] ?? 'unknown'),
                'model_type' => (string) ($record['model_type'] ?? 'market_model'),
                'version' => (string) ($record['version'] ?? '1.0.0'),
                'sport' => (string) ($record['sport'] ?? 'football'),
                'market' => (string) ($record['market'] ?? 'match_result'),
                'markets' => is_array($record['markets'] ?? null) ? $record['markets'] : [$record['market'] ?? 'match_result'],
                'task' => isset($record['task']) ? (string) $record['task'] : null,
                'status' => (string) ($record['status'] ?? MlModel::STATUS_REGISTERED),
                'is_champion' => (bool) ($record['is_champion'] ?? false),
                'is_incumbent' => (bool) ($record['is_incumbent'] ?? false),
                'dataset_version' => isset($record['dataset_version']) ? (string) $record['dataset_version'] : null,
                'training_date' => $this->date($record['training_date'] ?? $record['trained_at'] ?? null),
                'training_duration_ms' => isset($record['training_duration_ms']) ? (int) $record['training_duration_ms'] : null,
                'features_used' => is_array($record['features_used'] ?? null) ? $record['features_used'] : [],
                'hyperparameters' => is_array($record['hyperparameters'] ?? null) ? $record['hyperparameters'] : [],
                'validation_metrics' => is_array($record['validation_metrics'] ?? null) ? $record['validation_metrics'] : [],
                'calibration_metrics' => is_array($record['calibration_metrics'] ?? null) ? $record['calibration_metrics'] : [],
                'artifact_path' => isset($record['artifact_path']) ? (string) $record['artifact_path'] : null,
                'promotion_recommendation' => is_array($record['promotion_recommendation'] ?? null) ? $record['promotion_recommendation'] : [],
                'member_ids' => is_array($record['member_ids'] ?? null) ? $record['member_ids'] : null,
                'member_weights' => is_array($record['member_weights'] ?? null) ? $record['member_weights'] : null,
                'approved_by' => isset($record['approved_by']) ? (string) $record['approved_by'] : null,
                'promoted_at' => $this->date($record['promoted_at'] ?? null),
                'metadata' => $metadata,
                'last_synced_at' => now(),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $comparison
     */
    public function syncComparison(array $comparison): MlModelComparison
    {
        return MlModelComparison::updateOrCreate(
            ['comparison_id' => (string) ($comparison['id'] ?? $comparison['comparison_id'] ?? uniqid('cmp_', true))],
            [
                'sport' => (string) ($comparison['sport'] ?? 'football'),
                'market' => (string) ($comparison['market'] ?? 'match_result'),
                'task' => isset($comparison['task']) ? (string) $comparison['task'] : null,
                'dataset_version' => isset($comparison['dataset_version']) ? (string) $comparison['dataset_version'] : null,
                'samples' => (int) ($comparison['samples'] ?? 0),
                'folds' => isset($comparison['folds']) ? (int) $comparison['folds'] : null,
                'ranking' => is_array($comparison['ranking'] ?? null) ? $comparison['ranking'] : [],
                'best_algorithm' => isset($comparison['best_algorithm']) ? (string) $comparison['best_algorithm'] : null,
                'best_metrics' => is_array($comparison['best_metrics'] ?? null) ? $comparison['best_metrics'] : [],
                'results' => is_array($comparison['algorithms'] ?? $comparison['results'] ?? null) ? ($comparison['algorithms'] ?? $comparison['results']) : [],
                'generated_at' => $this->date($comparison['generated_at'] ?? $comparison['created_at'] ?? null),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $record
     */
    public function syncEnsemble(array $record): ?MlEnsemble
    {
        $modelId = (string) ($record['model_id'] ?? '');
        if ($modelId === '') {
            return null;
        }

        return MlEnsemble::updateOrCreate(
            ['model_id' => $modelId],
            [
                'name' => (string) ($record['name'] ?? $record['algorithm'] ?? 'Model ensemble'),
                'sport' => (string) ($record['sport'] ?? 'football'),
                'market' => (string) ($record['market'] ?? 'match_result'),
                'method' => (string) ($record['ensemble_method'] ?? str_replace('ensemble:', '', (string) ($record['algorithm'] ?? 'weighted_probability_average'))),
                'status' => (string) ($record['status'] ?? MlModel::STATUS_TRAINED),
                'member_ids' => is_array($record['member_ids'] ?? null) ? $record['member_ids'] : [],
                'member_weights' => is_array($record['member_weights'] ?? null) ? $record['member_weights'] : [],
                'validation_metrics' => is_array($record['validation_metrics'] ?? null) ? $record['validation_metrics'] : [],
                'calibration_metrics' => is_array($record['calibration_metrics'] ?? null) ? $record['calibration_metrics'] : [],
                'promotion_recommendation' => is_array($record['promotion_recommendation'] ?? null) ? $record['promotion_recommendation'] : [],
                'artifact_path' => isset($record['artifact_path']) ? (string) $record['artifact_path'] : null,
                'metadata' => is_array($record['metadata'] ?? null) ? $record['metadata'] : [],
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $deployment
     */
    public function syncDeployment(array $deployment): ?MlDeployment
    {
        $modelId = (string) ($deployment['model_id'] ?? '');
        $action = (string) ($deployment['action'] ?? '');
        if ($modelId === '' || $action === '') {
            return null;
        }

        return MlDeployment::updateOrCreate(
            [
                'deployment_id' => isset($deployment['id']) ? (int) $deployment['id'] : null,
                'action' => $action,
                'model_id' => $modelId,
                'sport' => (string) ($deployment['sport'] ?? 'football'),
                'market' => (string) ($deployment['market'] ?? 'match_result'),
            ],
            [
                'previous_model_id' => isset($deployment['previous_model_id']) ? (string) $deployment['previous_model_id'] : null,
                'actor' => isset($deployment['actor']) ? (string) $deployment['actor'] : null,
                'reason' => isset($deployment['reason']) ? (string) $deployment['reason'] : null,
                'validation_metrics' => is_array($deployment['validation_metrics'] ?? null) ? $deployment['validation_metrics'] : [],
                'decided_at' => $this->date($deployment['decided_at'] ?? null),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $report
     * @return int number of monitoring snapshots stored
     */
    public function syncMonitoringReport(array $report): int
    {
        $stored = 0;
        $generatedAt = $this->date($report['generated_at'] ?? null) ?? now();

        foreach (($report['monitoring'] ?? []) as $entry) {
            if (! is_array($entry) || empty($entry['model_id'])) {
                continue;
            }

            MlMonitoringSnapshot::updateOrCreate(
                [
                    'model_id' => (string) $entry['model_id'],
                    'captured_at' => $generatedAt->format('Y-m-d H:i:s'),
                ],
                [
                    'sport' => (string) ($entry['sport'] ?? 'football'),
                    'market' => isset($entry['market']) ? (string) $entry['market'] : null,
                    'live_metrics' => is_array($entry['live_metrics'] ?? null) ? $entry['live_metrics'] : [],
                    'calibration_metrics' => is_array($entry['calibration_metrics'] ?? null) ? $entry['calibration_metrics'] : [],
                    'feature_drift' => is_array($entry['feature_drift'] ?? null) ? $entry['feature_drift'] : [],
                    'degradation' => is_array($entry['degradation'] ?? null) ? $entry['degradation'] : [],
                    'payload' => $entry,
                ],
            );
            $stored++;
        }

        return $stored;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function catalog(): array
    {
        $raw = SystemSetting::get('ml.catalog');
        if (is_string($raw) && $raw !== '') {
            try {
                $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                if (is_array($decoded)) {
                    return $decoded;
                }
            } catch (Throwable) {
                // Fall through to the static fallback.
            }
        }

        return [
            'sports' => [],
            'algorithms' => array_map(
                fn (string $key): array => [
                    'key' => $key,
                    'label' => ucfirst(str_replace('_', ' ', $key)),
                    'family' => 'unknown',
                    'tasks' => ['classification', 'regression'],
                    'available' => true,
                    'availability_reason' => null,
                ],
                ['xgboost', 'lightgbm', 'catboost', 'logistic_regression', 'linear_regression', 'ridge_regression', 'lasso_regression', 'elastic_net', 'random_forest', 'extra_trees', 'mlp', 'deep_neural_network'],
            ),
        ];
    }

    private function date(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            if ($value instanceof Carbon) {
                return $value;
            }
            if (is_numeric($value)) {
                return Carbon::createFromTimestamp((int) $value);
            }

            return Carbon::parse((string) $value);
        } catch (Throwable) {
            return null;
        }
    }
}
