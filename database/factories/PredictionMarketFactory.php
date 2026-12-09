<?php

namespace Database\Factories;

use App\Models\PredictionMarket;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PredictionMarket>
 */
class PredictionMarketFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'code' => Str::slug($name, '_'),
            'name' => Str::title($name),
            'category' => 'goals',
            'is_active' => true,
            'supports_direct_booking' => true,
        ];
    }
}
