<?php

namespace Database\Factories;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Fixture>
 */
class FixtureFactory extends Factory
{
    public function definition(): array
    {
        return [
            'league_id' => League::factory(),
            'home_team_id' => Team::factory(),
            'away_team_id' => Team::factory(),
            'kickoff_at' => now()->addHours(fake()->numberBetween(2, 72)),
            'status' => FixtureStatus::Scheduled,
            'season' => 2026,
            'is_featured' => false,
        ];
    }

    public function finished(int $homeScore = 2, int $awayScore = 1): static
    {
        return $this->state(fn (): array => [
            'kickoff_at' => now()->subHours(3),
            'status' => FixtureStatus::Finished,
            'home_score' => $homeScore,
            'away_score' => $awayScore,
            'ht_home_score' => 1,
            'ht_away_score' => 0,
        ]);
    }
}
