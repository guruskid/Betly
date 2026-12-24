<?php

namespace Database\Factories;

use App\Models\MlEnsemble;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MlEnsemble>
 */
class MlEnsembleFactory extends Factory
{
    protected $model = MlEnsemble::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'model_id' => 'ensemble-'.Str::lower(Str::random(10)),
            'name' => fake()->words(2, true),
            'sport' => 'football',
            'market' => 'match_result',
            'method' => 'weighted_probability_average',
            'status' => 'challenger',
            'member_ids' => ['model-a', 'model-b'],
            'member_weights' => ['model-a' => 0.5, 'model-b' => 0.5],
            'validation_metrics' => ['samples' => 40, 'log_loss' => 0.9, 'brier_score' => 0.55],
            'calibration_metrics' => ['method' => 'weighted_average'],
            'promotion_recommendation' => ['recommended' => true, 'reasons' => ['Improved out-of-sample.']],
            'artifact_path' => 'models/football/match_result/ensemble.joblib',
            'metadata' => [],
        ];
    }
}
