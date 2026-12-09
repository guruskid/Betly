<?php

namespace Database\Factories;

use App\Models\League;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<League>
 */
class LeagueFactory extends Factory
{
    public function definition(): array
    {
        return [
            'provider_id' => null,
            'name' => fake()->unique()->city().' Premier League',
            'short_name' => fake()->city(),
            'country' => fake()->country(),
            'logo_url' => null,
            'season' => 2026,
            'is_active' => true,
            'priority' => fake()->numberBetween(1, 20),
        ];
    }
}
