<?php

namespace Tests\Feature;

use App\Models\BettingSlip;
use App\Models\BettingSlipSelection;
use App\Models\Fixture;
use App\Models\Plan;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\User;
use App\Services\Billing\SubscriptionService;
use App\Services\Bookmakers\BettingSlipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class BetKingBookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_betking_guest_booking_returns_a_verified_code(): void
    {
        [$slip] = $this->slipWithSelection();

        $this->fakeBetKing();

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('TESTKING', $result->code);

        $slip->refresh();
        $this->assertSame('TESTKING', $slip->code);
        $this->assertSame('confirmed', $slip->code_status->value);
    }

    public function test_generate_route_produces_a_code_and_shows_it_on_the_slip(): void
    {
        [$slip] = $this->slipWithSelection();

        $this->fakeBetKing();

        $this->actingAs($slip->user)
            ->post(route('slips.generate', $slip->share_token))
            ->assertRedirect();

        $this->assertSame('TESTKING', $slip->fresh()->code);

        $this->actingAs($slip->user)
            ->get(route('slips.show', $slip->share_token))
            ->assertOk()
            ->assertSee('TESTKING')
            ->assertSee('Bookmaker-confirmed code');
    }

    public function test_no_code_is_stored_when_betking_does_not_list_the_match(): void
    {
        [$slip] = $this->slipWithSelection();

        $this->fakeBetKing(['event' => 'Somebody Else - Another Team']);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertNull($result->code);
        $this->assertNull($slip->fresh()->code);
    }

    public function test_code_is_discarded_when_verification_fails(): void
    {
        [$slip] = $this->slipWithSelection();

        $this->fakeBetKing(['verify' => false]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertNull($slip->fresh()->code);
    }

    public function test_betking_rate_limit_is_reported_as_a_retry_not_a_missing_match(): void
    {
        [$slip] = $this->slipWithSelection();

        Sleep::fake();

        Http::fake([
            '*/api/feeds/prematch/GetPagedEvents/*' => Http::response('Too Many Requests', 429),
        ]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertNull($result->code);
        $this->assertStringContainsString('limiting code requests', $result->message);
        $this->assertStringNotContainsString('does not currently list', $result->message);
    }

    public function test_betking_code_is_not_stored_when_verification_is_temporarily_unavailable(): void
    {
        [$slip] = $this->slipWithSelection();

        Sleep::fake();

        $this->fakeBetKing(['verify_unavailable' => true]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertNull($slip->fresh()->code);
        $this->assertStringContainsString('verification service is busy', $result->message);
    }

    public function test_over_zero_point_five_goal_line_is_booked(): void
    {
        [$slip] = $this->slipWithSelection(
            marketCode: 'over_under_0_5',
            outcomeCode: 'over_0_5',
            outcomeLabel: 'Over 0.5 Goals',
        );

        $this->fakeBetKing(['goal_line' => 0.5]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());

        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), '/bet/Book/')) {
                return false;
            }

            $selection = $request->data()['Odds'][0] ?? [];

            return ($selection['MarketTypeId'] ?? null) === 160
                && ($selection['SelectionName'] ?? null) === 'Over'
                && ($selection['OddValue'] ?? null) === 1.05;
        });
    }

    public function test_half_time_goal_line_is_booked_from_betking_event_detail(): void
    {
        [$slip] = $this->slipWithSelection(
            marketCode: 'ht_over_under_2_5',
            outcomeCode: 'under_2_5',
            outcomeLabel: 'Under 2.5 First-Half Goals',
        );

        $this->fakeBetKing(['half_time_line' => 2.5]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());

        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), '/bet/Book/')) {
                return false;
            }

            $selection = $request->data()['Odds'][0] ?? [];

            return ($selection['MarketTypeId'] ?? null) === 161
                && ($selection['SelectionName'] ?? null) === 'Under'
                && ($selection['OddValue'] ?? null) === 3.55;
        });
    }

    /**
     * @return array{0: BettingSlip}
     */
    private function slipWithSelection(
        string $marketCode = 'match_result',
        string $outcomeCode = 'home',
        string $outcomeLabel = 'Home Win',
    ): array {
        $this->seed();

        $user = User::factory()->create();
        $market = PredictionMarket::where('code', $marketCode)->firstOrFail();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay()->setTime(20, 0),
        ]);

        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => $outcomeCode,
            'outcome_label' => $outcomeLabel,
            'probability' => 55,
        ]);

        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        $slip = app(BettingSlipService::class)->create($user, 'betking', [$prediction->id]);

        return [$slip->load('selections.prediction.market')];
    }

    /**
     * @param  array{event?: string, verify?: bool, verify_unavailable?: bool, goal_line?: float, half_time_line?: float}  $options
     */
    private function fakeBetKing(array $options = []): void
    {
        $eventName = $options['event'] ?? null;
        $goalLine = $options['goal_line'] ?? null;
        $halfTimeLine = $options['half_time_line'] ?? null;

        $selection = BettingSlipSelection::query()->firstOrFail();
        $matchName = $eventName ?? $selection->home_team_name.' - '.$selection->away_team_name;
        $verify = $options['verify'] ?? true;
        $verifyUnavailable = $options['verify_unavailable'] ?? false;

        $collections = [[
            'OddCollectionID' => 839641648,
            'SpecialBetValue' => 0,
            'OddsType' => ['OddsTypeID' => 110, 'OddsTypeName' => '1X2'],
            'MatchOdds' => [
                ['MatchOddsID' => 2682851587, 'OddAttribute' => ['OddName' => '1'], 'Outcome' => ['OddOutcome' => 1.64, 'UnboostedOddValue' => null]],
                ['MatchOddsID' => 2682851592, 'OddAttribute' => ['OddName' => 'X'], 'Outcome' => ['OddOutcome' => 4.25, 'UnboostedOddValue' => null]],
                ['MatchOddsID' => 2682851605, 'OddAttribute' => ['OddName' => '2'], 'Outcome' => ['OddOutcome' => 4.85, 'UnboostedOddValue' => null]],
            ],
        ]];

        if ($goalLine !== null) {
            $collections[] = [
                'OddCollectionID' => 839641700,
                'SpecialBetValue' => $goalLine,
                'OddsType' => ['OddsTypeID' => 160, 'OddsTypeName' => 'Over/Under'],
                'MatchOdds' => [
                    ['MatchOddsID' => 2682851700, 'OddAttribute' => ['OddName' => 'Over'], 'Outcome' => ['OddOutcome' => 1.05, 'UnboostedOddValue' => null]],
                    ['MatchOddsID' => 2682851701, 'OddAttribute' => ['OddName' => 'Under'], 'Outcome' => ['OddOutcome' => 12.0, 'UnboostedOddValue' => null]],
                ],
            ];
        }

        $detailCollections = $halfTimeLine !== null ? [[
            'OddCollectionID' => 839641800,
            'SpecialBetValue' => $halfTimeLine,
            'OddsType' => ['OddsTypeID' => 161, 'OddsTypeName' => '1st Half - Total Goals '.$halfTimeLine],
            'MatchOdds' => [
                ['MatchOddsID' => 2682851800, 'OddAttribute' => ['OddName' => 'Over'], 'Outcome' => ['OddOutcome' => 1.29, 'UnboostedOddValue' => null]],
                ['MatchOddsID' => 2682851801, 'OddAttribute' => ['OddName' => 'Under'], 'Outcome' => ['OddOutcome' => 3.55, 'UnboostedOddValue' => null]],
            ],
        ]] : [];

        $event = [
            'ItemID' => 1006116472,
            'ItemName' => $matchName,
            'ItemDate' => '2026-12-10T21:00:00+01:00',
            'CategoryId' => 10000840,
            'CategoryName' => 'England',
            'TournamentId' => 20000863,
            'TournamentName' => 'Championship ',
            'SmartBetCode' => 116472,
            'EventCategory' => 'F',
            'OddsCollection' => $collections,
        ];

        Http::fake([
            '*/api/settings/globalvariables' => Http::response([
                'MaxNoOfSelections' => 40,
                'MinBetStake' => 150,
                'CurrencyId' => 16,
            ]),
            '*/api/feeds/prematch/GetPagedEvents/*' => Http::response([
                'TotalNoOfItems' => 1,
                'AreaMatches' => [[
                    'Items' => [$event],
                ]],
            ]),
            '*/api/feeds/prematch/event/*' => Http::response([
                'AreaMatches' => [
                    ['Items' => [array_merge($event, ['OddsCollection' => $collections])]],
                    ['Items' => [array_merge($event, ['OddsCollection' => $detailCollections])]],
                ],
            ]),
            '*/api/sports/v1/bet/Book/*' => Http::response([
                'ResponseStatus' => 1,
                'BookedCouponCode' => 'TESTKING',
            ]),
            '*/api/sports/v1/bet/Booked/*' => $verifyUnavailable
                ? Http::response('Service Unavailable', 503)
                : Http::response([
                    'ResponseStatus' => $verify ? 1 : 0,
                    'BookedCoupon' => $verify ? ['Odds' => [['MatchName' => $matchName]]] : null,
                ]),
        ]);
    }
}
