<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Team;
use App\Services\Prediction\FixtureFeatureBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrainingFeatureRangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_tiny_league_samples_fall_back_to_the_generic_prior(): void
    {
        [$league, $home, $away] = $this->makeLeagueAndTeams();

        Fixture::factory()->finished(8, 0)->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->subDays(3),
        ]);

        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->addDay(),
        ]);

        $features = app(FixtureFeatureBuilder::class)->build($fixture);

        $this->assertSame(1.45, $features['league']['avg_home_goals']);
        $this->assertSame(1.15, $features['league']['avg_away_goals']);
        $this->assertSame(1, $features['league']['sample_size']);
    }

    public function test_extreme_league_averages_are_clamped_to_the_engine_range(): void
    {
        [$league, $home, $away] = $this->makeLeagueAndTeams();

        for ($i = 1; $i <= 10; $i++) {
            Fixture::factory()->finished(6, 0)->create([
                'league_id' => $league->id,
                'home_team_id' => $home->id,
                'away_team_id' => $away->id,
                'kickoff_at' => now()->subDays(30 - $i),
            ]);
        }

        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->addDay(),
        ]);

        $features = app(FixtureFeatureBuilder::class)->build($fixture);

        $this->assertLessThanOrEqual(5, $features['league']['avg_home_goals']);
        $this->assertSame(4.5, $features['league']['avg_home_goals']);
        $this->assertSame(10, $features['league']['sample_size']);
    }

    /**
     * @return array{0: League, 1: Team, 2: Team}
     */
    private function makeLeagueAndTeams(): array
    {
        return [
            League::factory()->create(),
            Team::factory()->create(),
            Team::factory()->create(),
        ];
    }
}
