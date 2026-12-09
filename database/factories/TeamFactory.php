<?php

namespace Database\Factories;

use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Team>
 */
class TeamFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->city().' FC';

        return [
            'provider_id' => null,
            'name' => $name,
            'short_name' => Str::limit($name, 20, ''),
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'logo_url' => null,
            'country' => fake()->country(),
            'is_active' => true,
        ];
    }
}
