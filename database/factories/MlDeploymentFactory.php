<?php

namespace Database\Factories;

use App\Models\MlDeployment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MlDeployment>
 */
class MlDeploymentFactory extends Factory
{
    protected $model = MlDeployment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'deployment_id' => fake()->numberBetween(1, 10000),
            'action' => 'promote',
            'sport' => 'football',
            'market' => 'match_result',
            'model_id' => 'ml-'.Str::lower(Str::random(8)),
            'previous_model_id' => 'legacy-football',
            'actor' => 'admin@betly.test',
            'reason' => 'Validated improvement.',
            'validation_metrics' => ['log_loss' => 0.95],
            'decided_at' => now(),
        ];
    }
}
