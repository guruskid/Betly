<?php

namespace Database\Factories;

use App\Models\MlModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MlModel>
 */
class MlModelFactory extends Factory
{
    protected $model = MlModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $version = '1.0.'.fake()->numberBetween(0, 9);

        return [
            'model_id' => 'ml-'.fake()->unique()->lexify('??????').'-'.Str::lower(Str::random(8)),
            'algorithm' => 'xgboost',
            'model_type' => 'market_model',
            'version' => $version,
            'sport' => 'football',
            'market' => 'match_result',
            'markets' => ['match_result'],
            'task' => 'classification',
            'status' => MlModel::STATUS_CHALLENGER,
            'is_champion' => false,
            'is_incumbent' => false,
            'dataset_version' => 'ds_'.Str::lower(Str::random(12)),
            'training_date' => now()->subHour(),
            'training_duration_ms' => fake()->numberBetween(200, 5000),
            'features_used' => ['home_win_rate', 'away_win_rate', 'league_home_win_rate'],
            'hyperparameters' => ['n_estimators' => 140, 'max_depth' => 2],
            'validation_metrics' => [
                'samples' => 120,
                'accuracy' => 0.55,
                'log_loss' => 0.95,
                'brier_score' => 0.58,
                'calibration_error' => 0.05,
            ],
            'calibration_metrics' => ['method' => 'platt', 'ece_after' => 0.05],
            'artifact_path' => 'models/football/match_result/example.joblib',
            'promotion_recommendation' => ['recommended' => true, 'reasons' => ['Validated improvement.']],
            'last_synced_at' => now(),
        ];
    }

    public function production(): static
    {
        return $this->state(fn (): array => [
            'status' => MlModel::STATUS_PRODUCTION,
            'is_champion' => true,
            'promoted_at' => now(),
        ]);
    }

    public function legacy(): static
    {
        return $this->state(fn (): array => [
            'model_type' => 'legacy_bundle',
            'is_incumbent' => true,
        ]);
    }
}
