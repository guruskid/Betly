<?php

namespace Tests\Feature;

use App\Models\BettingSlip;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Plan;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\Team;
use App\Models\User;
use App\Services\Billing\SubscriptionService;
use App\Services\Bookmakers\BettingSlipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class Bet9jaBookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_bet9ja_creates_and_verifies_a_real_booking_code(): void
    {
        [$slip] = $this->slipWithSelection();

        $this->fakeBet9ja();

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('TEST9JA', $result->code);
        $this->assertSame('confirmed', $slip->fresh()->code_status->value);
        $this->assertSame('TEST9JA', $slip->fresh()->code);
    }

    public function test_bet9ja_matches_short_german_club_names(): void
    {
        [$slip] = $this->slipWithSelection('Hamburger SV', 'FC Schalke 04');

        $this->fakeBet9ja(['event' => 'Hamburg - Schalke']);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('TEST9JA', $result->code);
    }

    public function test_bet9ja_creates_a_goal_line_code_with_a_dotted_odds_key(): void
    {
        [$slip] = $this->slipWithSelection('AJ Auxerre', 'Toulouse', 'over_under_3_5', 'under_3_5', 'Under 3.5 Goals');

        $this->fakeBet9ja(['event' => 'Auxerre - Toulouse']);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('TEST9JA', $result->code);
    }

    public function test_bet9ja_creates_a_half_time_goal_line_code(): void
    {
        [$slip] = $this->slipWithSelection(
            'Dinamo Tirana',
            'KF Tirana',
            'ht_over_under_2_5',
            'under_2_5',
            'Under 2.5 First-Half Goals',
        );

        $this->fakeBet9ja(['odds' => [
            'S_1X2_1' => '1.7',
            'S_OU1T@2.5_U' => '1.12',
        ]]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('TEST9JA', $result->code);

        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), '/placebet/BookABetV2')) {
                return false;
            }

            $betslip = json_decode((string) ($request->data()['BETSLIP'] ?? ''), true);

            return array_key_exists('875883144$S_OU1T@2.5_U', $betslip['BETS'][0]['ODDS'] ?? []);
        });
    }

    public function test_bet9ja_loads_event_detail_when_the_list_omits_btts(): void
    {
        [$slip] = $this->slipWithSelection('Elche', 'Sevilla', 'btts', 'yes', 'Both Teams To Score — Yes');

        $this->fakeBet9ja(['event' => 'Elche - Sevilla']);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('TEST9JA', $result->code);
    }

    public function test_bet9ja_matches_wolves_short_name(): void
    {
        [$slip] = $this->slipWithSelection('Wolverhampton Wanderers', 'Millwall');

        $this->fakeBet9ja(['event' => 'Wolves - Millwall']);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('TEST9JA', $result->code);
    }

    public function test_bet9ja_explains_when_only_the_under_side_of_a_line_is_priced(): void
    {
        [$slip] = $this->slipWithSelection('Real Madrid', 'Osasuna', 'over_under_0_5', 'over_0_5', 'Over 0.5 Goals');

        // Bet9ja prices Under 0.5 at 24.00 on the biggest favourites and does
        // not publish Over 0.5 at all.
        $this->fakeBet9ja(['event' => 'Real Madrid - Osasuna', 'odds' => [
            'S_1X2_1' => '1.12',
            'S_OU@0.5_U' => '24',
            'S_OU@1.5_O' => '1.06',
        ]]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertNull($slip->fresh()->code);
        $this->assertStringContainsString('is listing Real Madrid vs Osasuna', $result->message);
        $this->assertStringContainsString('not offering Over 0.5 Goals', $result->message);
        $this->assertStringContainsString('only the Under side is priced', $result->message);
    }

    public function test_bet9ja_does_not_create_a_code_when_it_does_not_list_the_match(): void
    {
        [$slip] = $this->slipWithSelection();

        $this->fakeBet9ja(['event' => 'Somebody Else - Another Team']);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertNull($result->code);
        $this->assertStringContainsString('does not currently list', $result->message);
    }

    public function test_bet9ja_requests_use_the_browser_headers_its_edge_requires(): void
    {
        [$slip] = $this->slipWithSelection();

        $this->fakeBet9ja();

        app(BettingSlipService::class)->generateCode($slip);

        Http::assertSent(function (Request $request): bool {
            return str_contains($request->url(), 'PalimpsestAjax/GetSports')
                && $request->hasHeader('Accept-Language')
                && $request->hasHeader('Sec-Fetch-Site', 'same-origin');
        });
    }

    public function test_bet9ja_rate_limit_is_reported_as_a_retry_not_a_missing_match(): void
    {
        [$slip] = $this->slipWithSelection();

        Sleep::fake();

        Http::fake([
            '*/PalimpsestAjax/GetSports*' => Http::response('Access Denied', 403),
        ]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertNull($result->code);
        $this->assertStringContainsString('limiting code requests', $result->message);
        $this->assertStringNotContainsString('does not currently list', $result->message);
    }

    public function test_bet9ja_code_is_not_stored_when_verification_is_temporarily_unavailable(): void
    {
        [$slip] = $this->slipWithSelection();

        Sleep::fake();

        $this->fakeBet9ja(['coupon_unavailable' => true]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertFalse($result->isConfirmed());
        $this->assertNull($slip->fresh()->code);
        $this->assertStringContainsString('verification service is busy', $result->message);
    }

    /**
     * @return array{0: BettingSlip}
     */
    private function slipWithSelection(
        string $homeName = 'Liverpool',
        string $awayName = 'Leeds United',
        string $marketCode = 'match_result',
        string $outcomeCode = 'home',
        string $outcomeLabel = 'Home Win',
    ): array {
        $this->seed();

        $user = User::factory()->create();
        app(SubscriptionService::class)->activate($user, Plan::where('slug', 'pro-monthly')->firstOrFail());

        $league = League::factory()->create([
            'name' => 'Premier League',
            'country' => 'England',
            'priority' => 1,
        ]);
        $home = Team::factory()->create(['name' => $homeName, 'short_name' => $homeName]);
        $away = Team::factory()->create(['name' => $awayName, 'short_name' => $awayName]);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->addDay()->setTime(16, 0),
            'is_demo' => false,
        ]);
        $market = PredictionMarket::where('code', $marketCode)->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => $outcomeCode,
            'outcome_label' => $outcomeLabel,
            'probability' => 58,
            'is_recommended' => true,
        ]);

        $slip = app(BettingSlipService::class)->create($user, 'bet9ja', [$prediction->id]);

        return [$slip->load('selections.prediction.market', 'selections.fixture.league')];
    }

    /**
     * @param  array{event?: string, coupon_unavailable?: bool}  $options
     */
    private function fakeBet9ja(array $options = []): void
    {
        $fixture = Fixture::query()->firstOrFail();
        $eventName = $options['event'] ?? $fixture->homeTeam->name.' - '.$fixture->awayTeam->name;
        $couponUnavailable = $options['coupon_unavailable'] ?? false;
        $odds = $options['odds'] ?? null;

        Http::fake([
            '*/PalimpsestAjax/GetSports*' => Http::response([
                'R' => 'OK',
                'D' => [
                    'PAL' => [
                        '1' => [
                            'SG' => [
                                '11058' => [
                                    'SG_DESC' => 'England',
                                    'G' => [
                                        '170880' => [
                                            'G_DESC' => 'Premier League',
                                            'D' => $fixture->kickoff_at->copy()->addDays(5)->toDateTimeString(),
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ]),
            '*/PalimpsestAjax/GetEventsInGroup*' => Http::response([
                'R' => 'OK',
                'D' => [
                    'E' => [[
                        'ID' => 875883144,
                        'C' => '5725',
                        'DS' => $eventName,
                        'STARTDATE' => $fixture->kickoff_at->toDateTimeString(),
                        'SG' => 'England',
                        'GN' => 'Premier League',
                        'O' => ['S_1X2_1' => '1.7', 'S_OU@3.5_U' => '1.39'],
                    ]],
                ],
            ]),
            '*/PalimpsestAjax/GetEvent*' => Http::response([
                'R' => 'OK',
                'D' => [
                    'ID' => 875883144,
                    'C' => '5725',
                    'DS' => $eventName,
                    'STARTDATE' => $fixture->kickoff_at->toDateTimeString(),
                    'SG' => 'England',
                    'GN' => 'Premier League',
                    'O' => $odds ?? [
                        'S_1X2_1' => '1.7',
                        'S_OU@3.5_U' => '1.39',
                        'S_GGNG_Y' => '1.72',
                    ],
                ],
            ]),
            '*/placebet/BookABetV2*' => Http::response([
                'status' => 1,
                'data' => [['RIS' => 'TEST9JA']],
            ]),
            '*/CouponAjax/GetBookABetCouponV2*' => $couponUnavailable
                ? Http::response('Service Unavailable', 503)
                : Http::response([
                    'R' => 'OK',
                    'D' => ['BTYPE' => 3],
                ]),
        ]);
    }
}
