<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Models\SystemSetting;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PredictionDeskAndHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        SystemSetting::put('football.data_mode', 'live', 'string', 'football');
    }

    public function test_desk_falls_back_to_labelled_sample_fixtures_when_live_has_none_today(): void
    {
        $league = League::factory()->create([
            'name' => 'Demo League',
            'short_name' => 'Demo League',
            'is_active' => true,
        ]);
        $home = Team::factory()->create(['name' => 'Demo Home', 'short_name' => 'Demo Home']);
        $away = Team::factory()->create(['name' => 'Demo Away', 'short_name' => 'Demo Away']);

        Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->addHours(2),
            'status' => FixtureStatus::Scheduled,
            'is_demo' => true,
            'external_payload' => ['demo' => true],
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Demo Home')
            ->assertSee('Demo Away')
            ->assertSee('Sample data')
            ->assertSee('No live fixtures in this view');
    }

    public function test_prediction_desk_shows_a_quick_add_button_for_the_model_pick(): void
    {
        $league = League::factory()->create(['name' => 'Premier League', 'short_name' => 'PL', 'is_active' => true]);
        $home = Team::factory()->create(['name' => 'Arsenal', 'short_name' => 'Arsenal']);
        $away = Team::factory()->create(['name' => 'Leeds United', 'short_name' => 'Leeds']);

        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->addHours(2),
            'status' => FixtureStatus::Scheduled,
            'is_demo' => false,
        ]);

        $market = PredictionMarket::factory()->create([
            'code' => 'match_result',
            'name' => 'Match Result',
            'is_active' => true,
        ]);

        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Arsenal',
            'is_recommended' => true,
            'probability' => 62,
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Arsenal')
            ->assertSee(route('builder.add', $prediction), false)
            ->assertSee('to builder');
    }

    public function test_builder_only_lists_fixtures_that_are_open_for_predictions(): void
    {
        $market = PredictionMarket::factory()->create([
            'code' => 'match_result',
            'name' => 'Match Result',
            'is_active' => true,
        ]);

        $live = Fixture::factory()->create([
            'kickoff_at' => now()->subHour(),
            'status' => FixtureStatus::Live,
        ]);
        $livePrediction = Prediction::factory()->create([
            'fixture_id' => $live->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Closed Pick',
            'is_recommended' => true,
        ]);

        $open = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'status' => FixtureStatus::Scheduled,
        ]);
        $openPrediction = Prediction::factory()->create([
            'fixture_id' => $open->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Open Pick',
            'is_recommended' => true,
        ]);

        $this->get(route('builder.index'))
            ->assertOk()
            ->assertSee(route('builder.add', $openPrediction), false)
            ->assertDontSee(route('builder.add', $livePrediction), false)
            ->assertSee('Open Pick')
            ->assertDontSee('Closed Pick');
    }

    public function test_history_falls_back_to_retrospective_results_before_live_results_exist(): void
    {
        PredictionHistory::query()->create([
            'fixture_label' => 'Past Model Result',
            'league_name' => 'Past League',
            'market_name' => 'Match Result',
            'market_category' => 'result',
            'outcome_label' => 'Home Win',
            'probability' => 58,
            'confidence' => 'medium',
            'status' => 'won',
            'is_backtest' => true,
            'is_primary' => true,
            'kickoff_at' => now()->subDays(3),
            'settled_at' => now()->subDays(3),
            'snapshot' => ['actual_outcome' => 'Home Win'],
        ]);

        $this->get(route('results.index'))
            ->assertOk()
            ->assertSee('Past Model Result')
            ->assertSee('No live picks have settled yet');
    }

    public function test_prediction_history_hides_backtests_unless_requested(): void
    {
        PredictionHistory::query()->create([
            'fixture_label' => 'Live Match',
            'league_name' => 'Live League',
            'market_name' => 'Match Result',
            'market_category' => 'result',
            'outcome_label' => 'Home Win',
            'probability' => 61,
            'confidence' => 'medium',
            'status' => 'won',
            'is_backtest' => false,
            'is_primary' => true,
            'kickoff_at' => now()->subDay(),
            'snapshot' => ['actual_outcome' => 'Home Win'],
        ]);

        PredictionHistory::query()->create([
            'fixture_label' => 'Backtest Match',
            'league_name' => 'Backtest League',
            'market_name' => 'Match Result',
            'market_category' => 'result',
            'outcome_label' => 'Away Win',
            'probability' => 44,
            'confidence' => 'low',
            'status' => 'lost',
            'is_backtest' => true,
            'is_primary' => true,
            'kickoff_at' => now()->subDays(2),
            'snapshot' => ['actual_outcome' => 'Home Win'],
        ]);

        $this->get(route('results.index'))
            ->assertOk()
            ->assertSee('Live Match')
            ->assertDontSee('Backtest Match');

        $this->get(route('results.index', ['source' => 'backtest']))
            ->assertOk()
            ->assertSee('Backtest Match')
            ->assertDontSee('Live Match');

        $this->get(route('results.index', ['source' => 'all']))
            ->assertOk()
            ->assertSee('Live Match')
            ->assertSee('Backtest Match');
    }
}
