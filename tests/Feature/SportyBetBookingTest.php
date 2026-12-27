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
use App\Services\Billing\SubscriptionService;
use App\Services\Bookmakers\BettingSlipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class SportyBetBookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_sportybet_guest_booking_returns_a_verified_code(): void
    {
        [$slip] = $this->slipWithSelection();

        $this->fakeSportyBet();

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('TESTSPORTY', $result->code);

        $slip->refresh();
        $this->assertSame('TESTSPORTY', $slip->code);
        $this->assertSame('confirmed', $slip->code_status->value);
        $this->assertNotNull($slip->expires_at);
    }

    public function test_no_code_is_stored_when_sportybet_does_not_list_the_match(): void
    {
        [$slip] = $this->slipWithSelection();

        $this->fakeSportyBet(['home' => 'Somebody Else']);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertNull($result->code);
        $this->assertNull($slip->fresh()->code);
        $this->assertSame(BookingCodeStatus::Manual, $result->status);
        $this->assertStringContainsString('does not currently list', $result->message);
        $this->assertStringContainsString('Remove any unlisted selection', $result->message);
        $this->assertStringNotContainsString('Nothing was created', $result->message);
    }

    public function test_sportybet_does_not_match_a_real_fixture_to_a_simulated_srl_event(): void
    {
        [$slip] = $this->slipWithSelection();
        $selection = $slip->selections->firstOrFail();

        $this->fakeSportyBet([
            'home' => $selection->home_team_name.' SRL',
            'away' => $selection->away_team_name.' SRL',
        ]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertNull($result->code);
        $this->assertStringContainsString('does not currently list', $result->message);
    }

    public function test_the_half_goal_line_is_booked_with_sportybet_market_18(): void
    {
        [$slip] = $this->slipWithSelection(
            marketCode: 'over_under_0_5',
            outcomeCode: 'over_0_5',
            outcomeLabel: 'Over 0.5 Goals',
        );

        $this->fakeSportyBet([], marketId: '18', outcomeId: '12');

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('TESTSPORTY', $result->code);

        Http::assertSent(function (Request $request): bool {
            if (! str_ends_with($request->url(), '/orders/share')) {
                return false;
            }

            $data = $request->data();

            return ($data['selections'][0]['marketId'] ?? null) === '18'
                && ($data['selections'][0]['specifier'] ?? null) === 'total=0.5';
        });
    }

    public function test_code_is_discarded_when_verification_fails(): void
    {
        [$slip] = $this->slipWithSelection();

        $this->fakeSportyBet(['verify' => false]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertNull($slip->fresh()->code);
    }

    public function test_goal_line_code_is_booked_without_loading_full_market_details(): void
    {
        [$slip] = $this->slipWithSelection(
            marketCode: 'over_under_3_5',
            outcomeCode: 'under_3_5',
            outcomeLabel: 'Under 3.5 Goals',
        );

        $this->fakeSportyBet([], marketId: '18', outcomeId: '13');

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('TESTSPORTY', $result->code);

        Http::assertSent(function (Request $request): bool {
            if (! str_ends_with($request->url(), '/orders/share')) {
                return false;
            }

            $leg = $request->data()['selections'][0] ?? [];

            return ($leg['marketId'] ?? null) === '18'
                && ($leg['specifier'] ?? null) === 'total=3.5'
                && ($leg['outcomeId'] ?? null) === '13';
        });

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'factsCenter/event'));
    }

    public function test_goal_streak_market_is_booked_with_sportybet_market_60022(): void
    {
        [$slip] = $this->slipWithSelection(
            marketCode: 'away_team_streak_3',
            outcomeCode: 'no',
            outcomeLabel: 'No',
        );

        $this->fakeSportyBet([], marketId: '60022', outcomeId: '76');

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('TESTSPORTY', $result->code);

        Http::assertSent(function (Request $request): bool {
            if (! str_ends_with($request->url(), '/orders/share')) {
                return false;
            }

            $leg = $request->data()['selections'][0] ?? [];

            return ($leg['marketId'] ?? null) === '60022'
                && ($leg['outcomeId'] ?? null) === '76'
                && ($leg['specifier'] ?? null) === null;
        });
    }

    public function test_half_time_goal_line_code_uses_market_68_and_the_line(): void
    {
        [$slip] = $this->slipWithSelection(
            marketCode: 'ht_over_under_2_5',
            outcomeCode: 'under_2_5',
            outcomeLabel: 'Under 2.5 First-Half Goals',
        );

        $this->fakeSportyBet([], marketId: '68', outcomeId: '13');

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('TESTSPORTY', $result->code);

        Http::assertSent(function (Request $request): bool {
            if (! str_ends_with($request->url(), '/orders/share')) {
                return false;
            }

            $leg = $request->data()['selections'][0] ?? [];

            return ($leg['marketId'] ?? null) === '68'
                && ($leg['specifier'] ?? null) === 'total=2.5'
                && ($leg['outcomeId'] ?? null) === '13';
        });
    }

    public function test_unsupported_market_is_rejected_before_calling_sportybet(): void
    {
        [$slip] = $this->slipWithSelection(
            marketCode: 'set_winner',
            outcomeCode: 'home',
            outcomeLabel: 'Home',
        );

        Http::fake();

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertNull($slip->fresh()->code);
        $this->assertStringContainsString('Set Winner', $result->message);
        $this->assertStringContainsString('No enabled bookmaker offers an automatic code', $result->message);

        Http::assertNothingSent();
    }

    public function test_football_point_spread_uses_asian_handicap_market_16(): void
    {
        [$slip] = $this->slipWithSelection(
            marketCode: 'point_spread',
            outcomeCode: 'away',
            outcomeLabel: 'Away (0.0)',
        );

        $this->fakeSportyBet([], marketId: '16', outcomeId: '1715');

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('TESTSPORTY', $result->code);

        Http::assertSent(function (Request $request): bool {
            if (! str_ends_with($request->url(), '/orders/share')) {
                return false;
            }

            $leg = $request->data()['selections'][0] ?? [];

            return ($leg['marketId'] ?? null) === '16'
                && ($leg['specifier'] ?? null) === 'hcp=0'
                && ($leg['outcomeId'] ?? null) === '1715';
        });
    }

    public function test_markets_sportybet_lists_are_sent_without_local_blocking(): void
    {
        [$slip] = $this->slipWithSelection(
            marketCode: 'over_under_0_5',
            outcomeCode: 'over_0_5',
            outcomeLabel: 'Over 0.5 Goals',
        );

        $this->fakeSportyBet([], marketId: '18', outcomeId: '12');

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('TESTSPORTY', $result->code);
        $this->assertSame('confirmed', $slip->fresh()->code_status->value);
    }

    public function test_shortened_bookmaker_names_still_match_the_fixture(): void
    {
        [$slip] = $this->slipWithSelection();

        $slip->selections()->update([
            'home_team_name' => 'KV Mechelen',
            'away_team_name' => 'Union St. Gilloise',
        ]);
        $slip->load('selections.prediction.market');

        $this->fakeSportyBet([
            'home' => 'Yellow-Red KV Mechelen',
            'away' => 'Union Gilloise',
        ]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('TESTSPORTY', $result->code);
    }

    public function test_started_selections_are_reported_before_loading_the_feed(): void
    {
        [$slip] = $this->slipWithSelection();

        $slip->selections()->update(['kickoff_at' => now()->subMinutes(10)]);
        $slip->load('selections.prediction.market');

        Http::fake();

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertNull($result->code);
        $this->assertStringContainsString('already kicked off', $result->message);
        $this->assertStringNotContainsString('does not currently list', $result->message);

        Http::assertNothingSent();
    }

    public function test_unmapped_tennis_market_is_rejected_before_calling_sportybet(): void
    {
        [$slip] = $this->slipWithSelection(
            marketCode: 'total_games',
            outcomeCode: 'over',
            outcomeLabel: 'Over',
        );

        Http::fake();

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertNull($slip->fresh()->code);
        $this->assertStringContainsString('Total Games', $result->message);

        Http::assertNothingSent();
    }

    public function test_rate_limited_sportybet_feed_reports_a_retry_message(): void
    {
        [$slip] = $this->slipWithSelection();

        Sleep::fake();

        Http::fake([
            '*/api/ng/factsCenter/pcUpcomingEvents*' => Http::response([
                'bizCode' => 19411,
                'innerMsg' => 'Rate Limit Exceeded',
                'message' => 'Rate limit exceeded. Please try again later.',
                'data' => [],
            ]),
        ]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertNull($result->code);
        $this->assertStringContainsString('limiting code requests', $result->message);
    }

    public function test_unavailable_sportybet_feed_reports_a_retry_not_a_missing_match(): void
    {
        [$slip] = $this->slipWithSelection();

        Sleep::fake();

        Http::fake([
            '*/api/ng/factsCenter/pcUpcomingEvents*' => Http::response([
                'bizCode' => 19000,
                'message' => 'Service temporarily unavailable',
                'data' => [],
            ]),
        ]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertNull($result->code);
        $this->assertStringContainsString('temporary', $result->message);
        $this->assertStringNotContainsString('does not currently list', $result->message);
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

        $slip = app(BettingSlipService::class)->create($user, 'sportybet', [$prediction->id]);

        return [$slip->load('selections.prediction.market')];
    }

    /**
     * @param  array{home?: string, away?: string, verify?: bool}  $options
     */
    private function fakeSportyBet(
        array $options = [],
        string $marketId = '1',
        string $outcomeId = '1',
    ): void {
        $selection = BettingSlipSelection::query()->firstOrFail();
        $home = $options['home'] ?? $selection->home_team_name;
        $away = $options['away'] ?? $selection->away_team_name;
        $verify = $options['verify'] ?? true;
        $deadline = now()->addDays(5)->getTimestampMs();

        Http::fake([
            '*/api/ng/factsCenter/pcUpcomingEvents*' => Http::response([
                'bizCode' => 10000,
                'data' => [
                    'totalNum' => 1,
                    'tournaments' => [[
                        'id' => 'sr:tournament:17',
                        'name' => 'Premier League',
                        'events' => [[
                            'eventId' => 'sr:match:75661408',
                            'homeTeamName' => $home,
                            'awayTeamName' => $away,
                            'estimateStartTime' => $selection->kickoff_at->getTimestampMs(),
                            'markets' => [[
                                'id' => '1',
                                'desc' => '1X2',
                                'specifier' => null,
                                'outcomes' => [
                                    ['id' => '1', 'desc' => 'Home', 'odds' => '2.10', 'isActive' => 1],
                                ],
                            ]],
                        ]],
                    ]],
                ],
            ]),
            '*/api/ng/factsCenter/event*' => Http::response([
                'bizCode' => 10000,
                'data' => [
                    'eventId' => 'sr:match:75661408',
                    'homeTeamName' => $home,
                    'awayTeamName' => $away,
                    'estimateStartTime' => $selection->kickoff_at->getTimestampMs(),
                    'markets' => [[
                        'id' => '1',
                        'desc' => '1X2',
                        'specifier' => null,
                        'outcomes' => [
                            ['id' => '1', 'desc' => 'Home', 'odds' => '2.10', 'isActive' => 1],
                            ['id' => '2', 'desc' => 'Draw', 'odds' => '3.40', 'isActive' => 1],
                            ['id' => '3', 'desc' => 'Away', 'odds' => '3.60', 'isActive' => 1],
                        ],
                    ]],
                ],
            ]),
            '*/api/ng/orders/share' => Http::response([
                'bizCode' => 10000,
                'isAvailable' => true,
                'message' => 'Success',
                'data' => [
                    'shareCode' => 'TESTSPORTY',
                    'deadline' => $deadline,
                    'ticket' => ['selections' => [[
                        'eventId' => 'sr:match:75661408',
                        'marketId' => $marketId,
                        'outcomeId' => $outcomeId,
                    ]]],
                ],
            ]),
            '*/api/ng/orders/share/*' => Http::response([
                'bizCode' => 10000,
                'data' => [
                    'shareCode' => $verify ? 'TESTSPORTY' : 'SOMETHINGELSE',
                    'deadline' => $deadline,
                    'ticket' => ['selections' => [[
                        'eventId' => $verify ? 'sr:match:75661408' : 'sr:match:999',
                        'marketId' => $marketId,
                        'outcomeId' => $outcomeId,
                    ]]],
                ],
            ]),
        ]);
    }
}
