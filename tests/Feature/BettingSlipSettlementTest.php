<?php

namespace Tests\Feature;

use App\Enums\BettingSlipStatus;
use App\Enums\BookingCodeStatus;
use App\Enums\FixtureStatus;
use App\Enums\PredictionConfidence;
use App\Enums\PredictionStatus;
use App\Models\BettingSlip;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\PredictionResult;
use App\Models\Team;
use App\Models\User;
use App\Services\Bookmakers\BettingSlipSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class BettingSlipSettlementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_slip_is_lost_as_soon_as_one_leg_loses_even_with_pending_legs(): void
    {
        $user = User::factory()->create();
        $market = PredictionMarket::where('code', 'double_chance')->firstOrFail();
        $finished = Fixture::factory()->create([
            'status' => FixtureStatus::Finished,
            'home_score' => 2,
            'away_score' => 2,
            'kickoff_at' => now()->subHours(2),
        ]);
        $upcoming = Fixture::factory()->create([
            'status' => FixtureStatus::Scheduled,
            'kickoff_at' => now()->addHours(2),
        ]);

        $lost = Prediction::factory()->create([
            'fixture_id' => $finished->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home_or_away',
            'outcome_label' => 'Home or Away',
            'probability' => 74.6,
            'confidence' => PredictionConfidence::High,
        ]);
        $pending = Prediction::factory()->create([
            'fixture_id' => $upcoming->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home_or_draw',
            'outcome_label' => 'Home or Draw',
            'probability' => 81.2,
            'confidence' => PredictionConfidence::High,
        ]);

        PredictionResult::create([
            'prediction_id' => $lost->id,
            'status' => PredictionStatus::Lost,
            'actual_outcome' => 'Draw',
            'home_score' => 2,
            'away_score' => 2,
            'resolved_at' => now(),
        ]);

        $slip = $this->makeSlip($user, [$lost, $pending]);

        $settled = app(BettingSlipSettlementService::class)->settlePending();

        $slip->refresh();
        $this->assertSame(1, $settled);
        $this->assertSame(BettingSlipStatus::Lost, $slip->status);
        $this->assertNotNull($slip->settled_at);
    }

    public function test_slip_wins_when_all_legs_are_settled_won_or_void(): void
    {
        $user = User::factory()->create();
        $market = PredictionMarket::where('code', 'double_chance')->firstOrFail();
        $fixture = Fixture::factory()->create([
            'status' => FixtureStatus::Finished,
            'home_score' => 2,
            'away_score' => 2,
            'kickoff_at' => now()->subHours(2),
        ]);

        $won = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home_or_draw',
            'outcome_label' => 'Home or Draw',
        ]);
        $void = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'draw_or_away',
            'outcome_label' => 'Draw or Away',
        ]);

        PredictionResult::create([
            'prediction_id' => $won->id,
            'status' => PredictionStatus::Won,
            'actual_outcome' => 'Won',
            'resolved_at' => now(),
        ]);
        PredictionResult::create([
            'prediction_id' => $void->id,
            'status' => PredictionStatus::Void,
            'actual_outcome' => 'Void',
            'resolved_at' => now(),
        ]);

        $slip = $this->makeSlip($user, [$won, $void]);

        app(BettingSlipSettlementService::class)->settlePending();

        $this->assertSame(BettingSlipStatus::Won, $slip->fresh()->status);
    }

    public function test_slip_with_only_void_legs_settles_as_void(): void
    {
        $user = User::factory()->create();
        $market = PredictionMarket::where('code', 'double_chance')->firstOrFail();
        $fixture = Fixture::factory()->create([
            'status' => FixtureStatus::Finished,
            'home_score' => 1,
            'away_score' => 0,
            'kickoff_at' => now()->subHours(2),
        ]);
        $void = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home_or_away',
            'outcome_label' => 'Home or Away',
        ]);

        PredictionResult::create([
            'prediction_id' => $void->id,
            'status' => PredictionStatus::Void,
            'actual_outcome' => 'Void',
            'resolved_at' => now(),
        ]);

        $slip = $this->makeSlip($user, [$void]);

        app(BettingSlipSettlementService::class)->settlePending();

        $this->assertSame(BettingSlipStatus::Void, $slip->fresh()->status);
    }

    public function test_settle_predictions_command_also_settles_finished_slips(): void
    {
        $user = User::factory()->create();
        $market = PredictionMarket::where('code', 'double_chance')->firstOrFail();
        $home = Team::factory()->create(['name' => 'Emirates Club']);
        $away = Team::factory()->create(['name' => 'Dibba Al Hisn']);
        $finished = Fixture::factory()->create([
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'status' => FixtureStatus::Finished,
            'home_score' => 2,
            'away_score' => 2,
            'ht_home_score' => 1,
            'ht_away_score' => 1,
            'kickoff_at' => now()->subHours(2),
        ]);
        $upcoming = Fixture::factory()->create([
            'status' => FixtureStatus::Scheduled,
            'kickoff_at' => now()->addHours(2),
        ]);

        $lost = Prediction::factory()->create([
            'fixture_id' => $finished->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home_or_away',
            'outcome_label' => 'Home or Away',
            'data_quality' => 0.8,
        ]);
        $pending = Prediction::factory()->create([
            'fixture_id' => $upcoming->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home_or_draw',
            'outcome_label' => 'Home or Draw',
            'data_quality' => 0.8,
        ]);

        $slip = $this->makeSlip($user, [$lost, $pending]);

        $this->artisan('betly:settle-predictions', ['--fixture' => $finished->id])
            ->assertExitCode(0);

        $slip->refresh();
        $this->assertSame(BettingSlipStatus::Lost, $slip->status);
        $this->assertSame(PredictionStatus::Lost, $lost->fresh()->result->status);
        $this->assertNull($pending->fresh()->result);
    }

    /**
     * @param  array<int, Prediction>  $predictions
     */
    private function makeSlip(User $user, array $predictions): BettingSlip
    {
        $slip = BettingSlip::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'status' => BettingSlipStatus::Confirmed,
            'code_status' => BookingCodeStatus::Unavailable,
            'selections_count' => count($predictions),
            'share_token' => Str::random(48),
            'meta' => ['created_from' => 'prediction_builder'],
        ]);

        foreach ($predictions as $index => $prediction) {
            $fixture = $prediction->fixture;
            $slip->selections()->create([
                'prediction_id' => $prediction->id,
                'fixture_id' => $fixture->id,
                'home_team_name' => $fixture->homeTeam->name,
                'away_team_name' => $fixture->awayTeam->name,
                'league_name' => $fixture->league->name,
                'market_name' => $prediction->market->name,
                'outcome_label' => $prediction->outcome_label,
                'probability' => $prediction->probability,
                'kickoff_at' => $fixture->kickoff_at,
                'sort_order' => $index,
            ]);
        }

        return $slip;
    }
}
