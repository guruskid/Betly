<?php

namespace Database\Factories;

use App\Models\MlModelComparison;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MlModelComparison>
 */
class MlModelComparisonFactory extends Factory
{
    protected $model = MlModelComparison::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'comparison_id' => 'cmp_'.Str::lower(Str::random(12)),
            'sport' => 'football',
            'market' => 'match_result',
            'task' => 'classification',
            'dataset_version' => 'ds_'.Str::lower(Str::random(12)),
            'samples' => 120,
            'folds' => 4,
            'ranking' => ['xgboost', 'logistic_regression'],
            'best_algorithm' => 'xgboost',
            'best_metrics' => ['log_loss' => 0.95, 'brier_score' => 0.58],
            'results' => [],
            'generated_at' => now(),
        ];
    }
}
