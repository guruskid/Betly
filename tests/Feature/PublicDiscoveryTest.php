<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\LeagueStanding;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\Team;
use App\Models\TeamForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_page_uses_slug_and_renders_public_discovery_data(): void
    {
        $this->seed();
        $team = Team::factory()->create(['name' => 'Discovery FC', 'slug' => 'discovery-fc']);
        $opponent = Team::factory()->create(['name' => 'Opposition FC']);
        $upcoming = Fixture::factory()->create([
            'home_team_id' => $team->id,
            'away_team_id' => $opponent->id,
        ]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        Prediction::factory()->create([
            'fixture_id' => $upcoming->id,
            'prediction_market_id' => $market->id,
            'outcome_label' => 'Discovery to win',
        ]);
        LeagueStanding::query()->create([
            'league_id' => $upcoming->league_id,
            'team_id' => $team->id,
            'season' => 2026,
            'position' => 3,
            'points' => 41,
        ]);
        TeamForm::query()->create([
            'team_id' => $team->id,
            'league_id' => $upcoming->league_id,
            'played_at' => now()->subDay(),
            'result' => 'W',
            'goals_for' => 2,
            'goals_against' => 1,
        ]);

        $this->get(route('teams.show', $team))
            ->assertOk()
            ->assertSee('Discovery FC')
            ->assertSee('Upcoming fixtures')
            ->assertSee('Recent form')
            ->assertSee('Discovery to win')
            ->assertSee('link rel="canonical"', false);
    }

    public function test_league_page_renders_standings_without_exposing_paid_market_predictions(): void
    {
        $this->seed();
        $fixture = Fixture::factory()->create();
        $premiumMarket = PredictionMarket::where('code', 'correct_score')->firstOrFail();
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $premiumMarket->id,
            'outcome_label' => 'Private premium score',
        ]);
        LeagueStanding::query()->create([
            'league_id' => $fixture->league_id,
            'team_id' => $fixture->home_team_id,
            'season' => 2026,
            'position' => 1,
            'points' => 44,
        ]);

        $this->get(route('leagues.show', $fixture->league))
            ->assertOk()
            ->assertSee($fixture->league->name)
            ->assertSee('Standings')
            ->assertSee($fixture->homeTeam->name)
            ->assertDontSee('Private premium score')
            ->assertSee('application/ld+json', false);
    }
}
