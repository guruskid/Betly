<?php

namespace Tests\Feature;

use App\Enums\BookingCodeStatus;
use App\Models\BettingSlip;
use App\Models\BettingSlipSelection;
use App\Models\Fixture;
use App\Models\Plan;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\User;
use App\Services\Billing\PlanAccessService;
use App\Services\Billing\SubscriptionService;
use App\Services\Bookmakers\BettingSlipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BookingCodePlanGateTest extends TestCase
{
    use RefreshDatabase;

    public function test_free_plan_slip_returns_manual_instructions_instead_of_a_code(): void
    {
        [$slip, $user] = $this->slipWithSelection();

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertSame(BookingCodeStatus::Manual, $result->status);
        $this->assertNull($result->code);
        $this->assertStringContainsString('Pro plan is required', $result->message);

        $slip->refresh();
        $this->assertNull($slip->code);
        $this->assertSame('manual', $slip->code_status->value);
        $this->assertSame('pro_required', $slip->meta['plan_gate']);
        $this->assertStringContainsString('upgrade', strtolower($slip->meta['manual_instructions']));
        $this->assertFalse(app(PlanAccessService::class)->hasPremium($user));
    }

    public function test_free_plan_slip_page_offers_an_upgrade_instead_of_code_generation(): void
    {
        [$slip, $user] = $this->slipWithSelection();

        $this->actingAs($user)
            ->get(route('slips.show', $slip->share_token))
            ->assertOk()
            ->assertSee('Upgrade to Pro')
            ->assertSee('Bookmaker codes are a Pro feature')
            ->assertDontSee('Generate BetKing Code');

        $this->actingAs($user)
            ->post(route('slips.generate', $slip->share_token))
            ->assertRedirect();

        $this->assertNull($slip->fresh()->code);
    }

    public function test_pro_plan_slip_can_still_request_and_receive_a_code(): void
    {
        [$slip] = $this->slipWithSelection(pro: true);

        $this->fakeBetKing();

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('TESTKING', $result->code);
        $this->assertSame('TESTKING', $slip->fresh()->code);
    }

    public function test_pro_plan_slip_page_shows_the_code_generation_action(): void
    {
        [$slip, $user] = $this->slipWithSelection(pro: true);

        $this->actingAs($user)
            ->get(route('slips.show', $slip->share_token))
            ->assertOk()
            ->assertSee('Generate BetKing code automatically')
            ->assertDontSee('Upgrade to Pro');
    }

    /**
     * @return array{0: BettingSlip, 1: User}
     */
    private function slipWithSelection(bool $pro = false): array
    {
        $this->seed();

        $user = User::factory()->create();

        if ($pro) {
            app(SubscriptionService::class)->activate(
                $user,
                Plan::where('slug', 'pro-monthly')->firstOrFail(),
            );
        }

        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay()->setTime(20, 0),
        ]);

        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 55,
        ]);

        $slip = app(BettingSlipService::class)->create($user, 'betking', [$prediction->id]);

        return [$slip->load('selections.prediction.market'), $user->fresh()];
    }

    private function fakeBetKing(): void
    {
        $selection = BettingSlipSelection::query()->firstOrFail();
        $matchName = $selection->home_team_name.' - '.$selection->away_team_name;

        Http::fake([
            '*/api/settings/globalvariables' => Http::response([
                'MaxNoOfSelections' => 40,
                'MinBetStake' => 150,
                'CurrencyId' => 16,
            ]),
            '*/api/feeds/prematch/GetPagedEvents/*' => Http::response([
                'TotalNoOfItems' => 1,
                'AreaMatches' => [[
                    'Items' => [[
                        'ItemID' => 1006116472,
                        'ItemName' => $matchName,
                        'ItemDate' => '2026-12-10T21:00:00+01:00',
                        'CategoryId' => 10000840,
                        'CategoryName' => 'England',
                        'TournamentId' => 20000863,
                        'TournamentName' => 'Championship ',
                        'SmartBetCode' => 116472,
                        'EventCategory' => 'F',
                        'OddsCollection' => [[
                            'OddCollectionID' => 839641648,
                            'SpecialBetValue' => 0,
                            'OddsType' => ['OddsTypeID' => 110, 'OddsTypeName' => '1X2'],
                            'MatchOdds' => [
                                ['MatchOddsID' => 2682851587, 'OddAttribute' => ['OddName' => '1'], 'Outcome' => ['OddOutcome' => 1.64, 'UnboostedOddValue' => null]],
                                ['MatchOddsID' => 2682851592, 'OddAttribute' => ['OddName' => 'X'], 'Outcome' => ['OddOutcome' => 4.25, 'UnboostedOddValue' => null]],
                                ['MatchOddsID' => 2682851605, 'OddAttribute' => ['OddName' => '2'], 'Outcome' => ['OddOutcome' => 4.85, 'UnboostedOddValue' => null]],
                            ],
                        ]],
                    ]],
                ]],
            ]),
            '*/api/sports/v1/bet/Book/*' => Http::response([
                'ResponseStatus' => 1,
                'BookedCouponCode' => 'TESTKING',
            ]),
            '*/api/sports/v1/bet/Booked/*' => Http::response([
                'ResponseStatus' => 1,
                'BookedCoupon' => ['Odds' => [['MatchName' => $matchName]]],
            ]),
        ]);
    }
}
