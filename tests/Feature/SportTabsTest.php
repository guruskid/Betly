<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Enums\PredictionConfidence;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\DemoSportsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SportTabsTest extends TestCase
{
    use RefreshDatabase;

    public function test_prediction_surfaces_render_enabled_sport_tabs_and_filter_by_sport(): void
    {
        $this->seed();
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        $football = Fixture::factory()->create([
            'sport' => 'football',
            'home_team_id' => Team::factory()->create(['name' => 'Sport Football FC'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Sport Athletic FC'])->id,
            'kickoff_at' => now()->addHours(2),
        ]);
        $basketball = Fixture::factory()->create([
            'sport' => 'basketball',
            'home_team_id' => Team::factory()->create(['name' => 'Sport Basketball FC'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Court Rovers'])->id,
            'kickoff_at' => now()->addHours(3),
        ]);

        $this->recommend($football, $market);
        $this->recommend($basketball, $market);

        $this->get(route('predictions.index'))
            ->assertOk()
            ->assertSee('aria-label="Sports"', false)->assertSee('data-sport-icon="football"', false)->assertSee('data-ajax="true"', false)
            ->assertSee('Football')
            ->assertSee('Basketball')
            ->assertDontSee('>Sport<', false)
            ->assertSee(route('predictions.index', ['sport' => 'football']), false)
            ->assertSee('Sport Football FC')
            ->assertDontSee('Sport Basketball FC');

        $this->get(route('predictions.index', ['sport' => 'basketball']))
            ->assertOk()
            ->assertSee('Sport Basketball FC')
            ->assertDontSee('Sport Football FC');

        // Unknown or disabled sports fall back to the default sport instead of
        // exposing an empty tab or board.
        $this->get(route('predictions.index', ['sport' => 'unknown_sport']))
            ->assertOk()
            ->assertSee('Sport Football FC')
            ->assertDontSee('Sport Basketball FC');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('aria-label="Sports"', false)->assertSee('data-sport-icon="football"', false)->assertSee('data-ajax="true"', false)
            ->assertSee(route('home', ['sport' => 'football']), false);
    }

    public function test_live_board_shows_all_sports_with_a_sport_indicator_on_each_match(): void
    {
        $this->seed();
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        $football = Fixture::factory()->create([
            'sport' => 'football',
            'status' => FixtureStatus::Live,
            'kickoff_at' => now()->subMinutes(30),
            'home_team_id' => Team::factory()->create(['name' => 'Live Football FC'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Live Visitors FC'])->id,
        ]);
        $basketball = Fixture::factory()->create([
            'sport' => 'basketball',
            'status' => FixtureStatus::Live,
            'kickoff_at' => now()->subMinutes(20),
            'home_team_id' => Team::factory()->create(['name' => 'Live Basketball FC'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Live Court FC'])->id,
        ]);

        $this->recommend($football, $market);
        $this->recommend($basketball, $market);

        $this->get(route('live.index'))
            ->assertOk()
            ->assertDontSee('aria-label="Sports"', false)
            ->assertSee('Live Football FC')
            ->assertSee('Live Basketball FC')
            ->assertSee('data-sport-badge="football"', false)
            ->assertSee('data-sport-badge="basketball"', false)
            ->assertSee('data-sport-icon="football"', false)
            ->assertSee('data-sport-icon="basketball"', false);
    }

    public function test_results_page_filters_history_and_league_options_by_sport(): void
    {
        $this->seed();
        $fixture = Fixture::factory()->create(['sport' => 'football', 'kickoff_at' => now()->subDay()]);

        foreach ([
            ['sport' => 'football', 'label' => 'Football History FC vs Visitors'],
            ['sport' => 'basketball', 'label' => 'Basketball History FC vs Visitors'],
        ] as $row) {
            PredictionHistory::query()->create([
                'fixture_id' => $fixture->id,
                'league_id' => $fixture->league_id,
                'sport' => $row['sport'],
                'fixture_label' => $row['label'],
                'league_name' => 'History League',
                'market_name' => 'Match Result',
                'market_category' => 'result',
                'outcome_label' => 'Home Win',
                'probability' => 55,
                'confidence' => 'medium',
                'status' => 'won',
                'is_backtest' => false,
                'is_primary' => true,
                'kickoff_at' => now()->subDay(),
                'settled_at' => now(),
                'snapshot' => ['market_code' => 'match_result', 'actual_outcome' => 'Home Win'],
            ]);
        }

        $this->get(route('results.index'))
            ->assertOk()
            ->assertSee('aria-label="Sports"', false)->assertSee('data-sport-icon="football"', false)->assertSee('data-ajax="true"', false)
            ->assertSee('Football')
            ->assertSee('Football History FC')
            ->assertDontSee('Basketball History FC');
    }

    public function test_enabled_sports_have_demo_fixtures_live_scores_and_results(): void
    {
        $this->seed();
        $this->seed(DemoSportsSeeder::class);

        $this->get(route('predictions.index', ['sport' => 'basketball']))
            ->assertOk()
            ->assertSee('NBA')
            ->assertSee('Los Angeles Lakers')
            ->assertSee('labelled sample data');

        $this->get(route('live.index'))
            ->assertOk()
            ->assertSee('ATP Tour')
            ->assertSee('Jannik Sinner')
            ->assertSee('data-sport-badge="tennis"', false)
            ->assertSee('data-demo-badge', false);

        $this->get(route('results.index', ['sport' => 'rugby']))
            ->assertOk()
            ->assertSee('Leinster vs Munster');
    }

    public function test_builder_recommended_picks_include_other_sports_with_a_sport_badge(): void
    {
        $this->seed();
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        $football = Fixture::factory()->create([
            'sport' => 'football',
            'home_team_id' => Team::factory()->create(['name' => 'Builder Football FC', 'short_name' => 'BFF'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Builder Athletic FC', 'short_name' => 'BAF'])->id,
            'kickoff_at' => now()->addHours(2),
        ]);
        Prediction::factory()->create([
            'fixture_id' => $football->id,
            'prediction_market_id' => $market->id,
            'outcome_label' => 'Football Builder Pick',
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        $this->seed(DemoSportsSeeder::class);

        $this->get(route('builder.index'))
            ->assertOk()
            ->assertSee('Recommended picks')
            ->assertSee('data-sport-badge="football"', false)
            ->assertSee('data-sport-badge="basketball"', false)
            ->assertSee('data-sport-badge="tennis"', false)
            ->assertSee('data-sport-badge="rugby"', false)
            ->assertSee('data-sport-badge="ice_hockey"', false)
            ->assertSee('data-sport-badge="cricket"', false)
            ->assertSee('Football Builder Pick')
            ->assertSee('NBA')
            ->assertSee('ATP Tour');
    }

    public function test_dashboard_recommended_for_you_includes_all_sports_with_indicators(): void
    {
        $this->seed();
        $user = User::factory()->create(['email_verified_at' => now()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        $football = Fixture::factory()->create([
            'sport' => 'football',
            'kickoff_at' => now()->addHours(2),
        ]);
        Prediction::factory()->create([
            'fixture_id' => $football->id,
            'prediction_market_id' => $market->id,
            'outcome_label' => 'Dashboard Football Pick',
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        $this->seed(DemoSportsSeeder::class);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Recommended for you')
            ->assertSee('data-sport-badge="football"', false)
            ->assertSee('data-sport-badge="basketball"', false)
            ->assertSee('data-sport-badge="tennis"', false)
            ->assertSee('data-sport-badge="rugby"', false)
            ->assertSee('data-sport-badge="ice_hockey"', false)
            ->assertSee('data-sport-badge="cricket"', false)
            ->assertSee('Dashboard Football Pick');
    }

    private function recommend(Fixture $fixture, PredictionMarket $market): void
    {
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 61.2,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);
    }
}
