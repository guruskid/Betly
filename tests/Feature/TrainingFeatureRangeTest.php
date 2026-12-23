<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\League;
use App\Models\MatchStatistic;
use App\Models\Team;
use App\Services\Prediction\FixtureFeatureBuilder;
use App\Services\Prediction\TrainingDatasetBuilder;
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

        $this->assertSame(1.62, $features['league']['avg_home_goals']);
        $this->assertSame(1.32, $features['league']['avg_away_goals']);
        $this->assertSame(2.94, $features['league']['avg_total_goals']);
        $this->assertSame(1, $features['league']['sample_size']);

        // A one-match sample must not leak a 100% home-win rate into the
        // engine's calibration base.
        $this->assertNull($features['league']['home_win_rate']);
        $this->assertNull($features['league']['draw_rate']);
        $this->assertNull($features['league']['over_2_5_rate']);
        $this->assertNull($features['league']['btts_rate']);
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
        $this->assertNotNull($features['league']['home_win_rate']);
        $this->assertNotNull($features['league']['draw_rate']);
    }

    public function test_team_positions_are_computed_from_results_when_standings_table_is_empty(): void
    {
        [$league, $home, $away] = $this->makeLeagueAndTeams();
        $third = Team::factory()->create();

        Fixture::factory()->finished(2, 0)->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->subDays(5),
        ]);
        Fixture::factory()->finished(1, 0)->create([
            'league_id' => $league->id,
            'home_team_id' => $away->id,
            'away_team_id' => $third->id,
            'kickoff_at' => now()->subDays(4),
        ]);
        Fixture::factory()->finished(1, 0)->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $third->id,
            'kickoff_at' => now()->subDays(3),
        ]);

        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->addDay(),
        ]);

        $features = app(FixtureFeatureBuilder::class)->build($fixture);

        $this->assertSame(1, $features['home']['standing_position']);
        $this->assertSame(2, $features['away']['standing_position']);
    }

    public function test_positions_reset_when_the_season_changes(): void
    {
        [$league, $home, $away] = $this->makeLeagueAndTeams();

        Fixture::factory()->finished(5, 0)->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'season' => 2025,
            'kickoff_at' => now()->subMonths(6),
        ]);

        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'season' => 2026,
            'kickoff_at' => now()->addDay(),
        ]);

        $features = app(FixtureFeatureBuilder::class)->build($fixture);

        $this->assertNull($features['home']['standing_position']);
        $this->assertNull($features['away']['standing_position']);
    }

    public function test_training_dataset_positions_are_scoped_to_the_fixture_season(): void
    {
        [$league, $home, $away] = $this->makeLeagueAndTeams();
        $third = Team::factory()->create();

        Fixture::factory()->finished(5, 0)->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'season' => 2025,
            'kickoff_at' => now()->subYear(),
        ]);
        Fixture::factory()->finished(1, 0)->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $third->id,
            'season' => 2026,
            'kickoff_at' => now()->subMonth(),
        ]);
        $target = Fixture::factory()->finished(1, 0)->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'season' => 2026,
            'kickoff_at' => now()->subDay(),
        ]);

        $dataset = app(TrainingDatasetBuilder::class)->build(true);
        $match = collect($dataset['matches'])->firstWhere('fixture_id', $target->id);

        $this->assertNotNull($match);
        $this->assertSame(1, $match['features']['home']['standing_position']);
        $this->assertNull($match['features']['away']['standing_position']);
    }

    public function test_feature_builder_populates_conceded_h2h_and_consensus_market_data(): void
    {
        [$league, $home, $away] = $this->makeLeagueAndTeams();

        $historical = Fixture::factory()->finished(2, 1)->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->subDays(2),
        ]);
        MatchStatistic::create([
            'fixture_id' => $historical->id,
            'team_id' => $home->id,
            'is_home' => true,
            'corners' => 6,
            'yellow_cards' => 1,
            'red_cards' => 0,
        ]);
        MatchStatistic::create([
            'fixture_id' => $historical->id,
            'team_id' => $away->id,
            'is_home' => false,
            'corners' => 3,
            'yellow_cards' => 2,
            'red_cards' => 1,
        ]);

        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->addDay(),
            'external_payload' => [
                'consensus_odds' => [
                    'home' => 2.0,
                    'draw' => 3.5,
                    'away' => 3.8,
                    'over_2_5' => 1.9,
                ],
            ],
        ]);

        $features = app(FixtureFeatureBuilder::class)->build($fixture);

        $this->assertSame(3.0, $features['home']['corners_against']);
        $this->assertSame(3.0, $features['home']['cards_against']);
        $this->assertSame(6.0, $features['away']['corners_against']);
        $this->assertSame(1.0, $features['away']['cards_against']);
        $this->assertSame(2.0, $features['h2h']['avg_home_goals']);
        $this->assertSame(1.0, $features['h2h']['avg_away_goals']);
        $this->assertTrue($features['market']['available']);
        $this->assertEqualsWithDelta(1 / 1.9, $features['market']['over_2_5_probability'], 0.0001);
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
