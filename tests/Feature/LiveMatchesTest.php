<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Enums\PredictionConfidence;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiveMatchesTest extends TestCase
{
    use RefreshDatabase;

    public function test_started_matches_are_not_listed_on_the_prediction_table(): void
    {
        $this->seed();

        $upcoming = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Upcoming United'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Upcoming Rovers'])->id,
            'kickoff_at' => now()->addHours(2),
        ]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        Prediction::factory()->create([
            'fixture_id' => $upcoming->id,
            'prediction_market_id' => $market->id,
            'data_quality' => 0.9,
            'is_recommended' => true,
        ]);

        Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Started City'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Started Rovers'])->id,
            'kickoff_at' => now()->subMinutes(30),
            'status' => FixtureStatus::Live,
            'minute' => 34,
            'home_score' => 1,
            'away_score' => 0,
        ]);

        $this->get(route('predictions.index'))
            ->assertOk()
            ->assertSee($upcoming->homeTeam->name)
            ->assertDontSee('Started City')
            ->assertDontSee('Started Rovers');
    }

    public function test_live_nav_shows_a_blinking_indicator_when_matches_are_live(): void
    {
        $this->seed();

        $this->get(route('predictions.index'))
            ->assertOk()
            ->assertDontSee('data-live-indicator', false);

        $live = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Live Indicator FC'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Live Indicator Rovers'])->id,
            'kickoff_at' => now()->subMinutes(20),
            'status' => FixtureStatus::Live,
            'minute' => 22,
            'home_score' => 0,
            'away_score' => 0,
        ]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        Prediction::factory()->create([
            'fixture_id' => $live->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 61.2,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        $this->get(route('predictions.index'))
            ->assertOk()
            ->assertSee('data-live-indicator', false)
            ->assertSee('live-nav-icon', false);
    }

    public function test_live_page_hides_in_play_matches_without_a_pre_match_pick(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'No Pick Live FC'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'No Pick Rovers'])->id,
            'kickoff_at' => now()->subMinutes(15),
            'status' => FixtureStatus::Live,
            'minute' => 18,
            'home_score' => 0,
            'away_score' => 1,
        ]);

        $this->assertSame(0, $fixture->predictions()->count());

        $this->get(route('live.index'))
            ->assertOk()
            ->assertDontSee('No Pick Live FC')
            ->assertDontSee('No Pick Rovers')
            ->assertDontSee('No pre-match pick published')
            ->assertDontSee('data-live-indicator', false)
            ->assertSee('No matches in play');
    }

    public function test_the_live_page_lists_and_searches_matches_in_play(): void
    {
        $this->seed();

        $live = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Live City'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Live Rovers'])->id,
            'kickoff_at' => now()->subMinutes(25),
            'status' => FixtureStatus::Live,
            'minute' => 52,
            'home_score' => 2,
            'away_score' => 1,
        ]);

        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        Prediction::factory()->create([
            'fixture_id' => $live->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 61.2,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        $halfTime = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Half Time FC'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Break United'])->id,
            'kickoff_at' => now()->subMinutes(50),
            'status' => FixtureStatus::Halftime,
            'home_score' => 0,
            'away_score' => 0,
        ]);
        Prediction::factory()->create([
            'fixture_id' => $halfTime->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'away',
            'outcome_label' => 'Away Win',
            'probability' => 48.5,
            'data_quality' => 0.9,
            'is_recommended' => true,
        ]);

        Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Not Started FC'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Later Rovers'])->id,
            'kickoff_at' => now()->addHours(3),
        ]);

        Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Finished Athletic'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Old Result Wanderers'])->id,
            'kickoff_at' => now()->subHours(5),
            'status' => FixtureStatus::Finished,
            'home_score' => 1,
            'away_score' => 1,
        ]);
        $recent = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Recent Home'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Recent Away'])->id,
            'kickoff_at' => now()->subHours(2),
            'status' => FixtureStatus::Finished,
            'home_score' => 2,
            'away_score' => 2,
        ]);
        Prediction::factory()->create([
            'fixture_id' => $recent->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 61.2,
            'data_quality' => 0.9,
            'is_recommended' => true,
        ]);

        $this->get(route('live.index'))
            ->assertOk()
            ->assertSee('Live scores')
            ->assertSee('Live City')
            ->assertSee('Live Rovers')
            ->assertSee('Half Time FC')
            ->assertSee("52'")
            ->assertSee('Half-time break')
            ->assertSee('Pre-match pick')
            ->assertSee('Home Win')
            ->assertSee('61.2')
            ->assertSee('across all sports')->assertDontSee('grouped by league')
            ->assertDontSee('Recent Home')
            ->assertDontSee('Recent Away')
            ->assertDontSee('Full time')
            ->assertDontSee('full-time')
            ->assertDontSee('Finished Athletic')
            ->assertDontSee('Not Started FC');

        $this->get(route('live.index', ['q' => 'Live City']))
            ->assertOk()
            ->assertSee('Live City')
            ->assertDontSee('Half Time FC');

        $this->get(route('live.index', ['q' => 'No Such Team']))
            ->assertOk()
            ->assertSee('No matches in play');
    }

    public function test_live_page_shows_the_pre_match_pick_without_a_pro_lock(): void
    {
        $this->seed();

        $market = PredictionMarket::where('code', 'over_under_2_5')->firstOrFail();
        $live = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Locked Pick Live FC'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Locked Pick Rovers'])->id,
            'kickoff_at' => now()->subMinutes(20),
            'status' => FixtureStatus::Live,
            'minute' => 24,
            'home_score' => 0,
            'away_score' => 0,
        ]);
        Prediction::factory()->create([
            'fixture_id' => $live->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'over',
            'outcome_label' => 'Over 2.5 Goals',
            'probability' => 77.0,
            'confidence' => PredictionConfidence::High,
            'data_quality' => 0.9,
            'is_recommended' => true,
        ]);

        $this->get(route('live.index'))
            ->assertOk()
            ->assertSee('Locked Pick Live FC')
            ->assertSee('Over 2.5 Goals')
            ->assertSee('77.0')
            ->assertDontSee('Unlock Pro to see the pre-match pick');
    }
}
