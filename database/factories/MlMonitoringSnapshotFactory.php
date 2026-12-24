<?php

namespace Database\Factories;

use App\Models\MlMonitoringSnapshot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MlMonitoringSnapshot>
 */
class MlMonitoringSnapshotFactory extends Factory
{
    protected $model = MlMonitoringSnapshot::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'model_id' => 'ml-example',
            'sport' => 'football',
            'market' => 'match_result',
            'live_metrics' => ['samples' => 40, 'log_loss' => 1.02, 'brier_score' => 0.61],
            'calibration_metrics' => ['ece_after' => 0.08],
            'feature_drift' => ['status' => 'stable'],
            'degradation' => ['status' => 'healthy', 'degraded' => false],
            'captured_at' => now(),
        ];
    }
}
