<?php

namespace Database\Factories;

use App\Enums\PredictionConfidence;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Prediction>
 */
class PredictionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'fixture_id' => Fixture::factory(),
            'prediction_market_id' => PredictionMarket::factory(),
            'model_version' => 'test-model-1.0',
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => fake()->randomFloat(2, 35, 80),
            'confidence' => PredictionConfidence::Medium,
            'explanation' => fake()->sentence(12),
            'is_recommended' => true,
            'is_experimental' => true,
            'generated_at' => now(),
        ];
    }
}
