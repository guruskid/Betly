<?php

namespace Tests\Feature;

use App\Enums\PredictionConfidence;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PredictionBrowsingTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitors_can_browse_and_filter_predictions(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'home_team_id' => Team::factory()->create(['name' => 'Arsenal'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Chelsea'])->id,
        ]);

        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 61.2,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        $this->get('/predictions')->assertOk()->assertSee('Arsenal')->assertSee('Chelsea');
        $this->get('/predictions?confidence=high')->assertOk()->assertSee('Arsenal');
        $this->get('/predictions?confidence=low')->assertOk()->assertDontSee('Arsenal');
        $this->get('/predictions?market=match_result')->assertOk()->assertSee('Home Win');

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('Arsenal')
            ->assertSee('Chelsea')
            ->assertSee('Market probabilities')
            ->assertSee('Home Win');
    }

    public function test_a_fixture_without_predictions_has_an_honest_pending_state(): void
    {
        $this->seed();
        $fixture = Fixture::factory()->create();

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('Predictions are being prepared');
    }

    public function test_followed_team_fixtures_are_prioritized_for_authenticated_visitors(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $followedTeam = Team::factory()->create(['name' => 'Followed United']);
        $ordinaryTeam = Team::factory()->create(['name' => 'Earlier FC']);
        $ordinary = Fixture::factory()->create([
            'home_team_id' => $ordinaryTeam->id,
            'kickoff_at' => now()->addHour(),
        ]);
        $followed = Fixture::factory()->create([
            'home_team_id' => $followedTeam->id,
            'kickoff_at' => now()->addDays(2),
        ]);
        $user->follows()->create([
            'followable_type' => Team::class,
            'followable_id' => $followedTeam->id,
        ]);

        $this->actingAs($user)
            ->get('/predictions')
            ->assertOk()
            ->assertSeeInOrder([$followed->homeTeam->name, $ordinary->homeTeam->name]);
    }
}
