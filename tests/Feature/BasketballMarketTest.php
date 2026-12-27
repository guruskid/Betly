<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Enums\PredictionConfidence;
use App\Enums\PredictionStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Plan;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\PredictionResult;
use App\Models\Team;
use App\Models\User;
use App\Services\Billing\SubscriptionService;
use App\Services\Bookmakers\BettingSlipService;
use App\Services\Bookmakers\BookingCodeResolver;
use App\Services\Bookmakers\BookmakerManager;
use App\Services\Bookmakers\PredictionMatcher;
use App\Services\Prediction\FixtureFeatureBuilder;
use App\Services\Prediction\PredictionSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BasketballMarketTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_fixture_feature_builder_exposes_synced_basketball_lines(): void
    {
        $fixture = $this->basketballFixture();
        $fixture->update([
            'external_payload' => [
                'basketball_odds' => [
                    'sportybet' => [
                        'point_spread_line' => -7.5,
                        'points_total_line' => 155.5,
                        'home_team_points_line' => 74.5,
                        'away_team_points_line' => 81.5,
                    ],
                ],
            ],
        ]);

        $features = app(FixtureFeatureBuilder::class)->build($fixture->fresh());

        $this->assertSame(-7.5, $features['market']['point_spread_line']);
        $this->assertSame(155.5, $features['market']['points_total_line']);
        $this->assertSame(74.5, $features['market']['home_team_points_line']);
        $this->assertSame(81.5, $features['market']['away_team_points_line']);
    }

    public function test_basketball_spread_total_and_team_lines_settle_against_the_stored_line(): void
    {
        $fixture = $this->basketballFixture(FixtureStatus::Finished);
        $fixture->update([
            'home_score' => 88,
            'away_score' => 82,
            'kickoff_at' => now()->subHours(3),
        ]);

        $spread = $this->prediction($fixture, 'point_spread', 'home', 'Home +7.5', -7.5);
        $total = $this->prediction($fixture, 'total_points', 'over', 'Over 165.5', 165.5);
        $team = $this->prediction($fixture, 'team_points', 'under', 'Under 85.5', 85.5);

        app(PredictionSettlementService::class)->settleFixture($fixture->fresh(), false);

        // Home won 88-82 (margin 6): Home +7.5 wins.
        $this->assertSame(PredictionStatus::Won, PredictionResult::where('prediction_id', $spread->id)->firstOrFail()->status);
        // Total 170 > 165.5: Over wins.
        $this->assertSame(PredictionStatus::Won, PredictionResult::where('prediction_id', $total->id)->firstOrFail()->status);
        // Home scored 88 > 85.5: Under loses.
        $this->assertSame(PredictionStatus::Lost, PredictionResult::where('prediction_id', $team->id)->firstOrFail()->status);
    }

    public function test_sportybet_books_basketball_point_spread_at_the_stored_handicap_line(): void
    {
        $fixture = $this->basketballFixture();
        $prediction = $this->prediction($fixture, 'point_spread', 'home', 'Home +7.5', -7.5);
        [, $slip] = $this->slip($fixture, $prediction, 'sportybet');

        Http::fake([
            '*/api/ng/factsCenter/pcUpcomingEvents*' => Http::response([
                'bizCode' => 10000,
                'data' => [
                    'totalNum' => 1,
                    'tournaments' => [[
                        'name' => 'NBB',
                        'events' => [[
                            'eventId' => 'sr:match:74320894',
                            'homeTeamName' => 'EC Uniao Corinthians',
                            'awayTeamName' => 'Mogi das Cruzes',
                            'estimateStartTime' => $fixture->kickoff_at->getTimestampMs(),
                        ]],
                    ]],
                ],
            ]),
            '*/api/ng/orders/share' => Http::response([
                'bizCode' => 10000,
                'message' => 'Success',
                'data' => [
                    'shareCode' => 'HOOPS123',
                    'deadline' => now()->addDay()->getTimestampMs(),
                    'ticket' => ['selections' => [[
                        'eventId' => 'sr:match:74320894',
                        'marketId' => '223',
                        'outcomeId' => '1714',
                    ]]],
                ],
            ]),
            '*/api/ng/orders/share/*' => Http::response([
                'bizCode' => 10000,
                'data' => [
                    'shareCode' => 'HOOPS123',
                    'deadline' => now()->addDay()->getTimestampMs(),
                    'ticket' => ['selections' => [[
                        'eventId' => 'sr:match:74320894',
                        'marketId' => '223',
                        'outcomeId' => '1714',
                    ]]],
                ],
            ]),
        ]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('HOOPS123', $result->code);

        Http::assertSent(function (Request $request): bool {
            if (! str_ends_with($request->url(), '/orders/share')) {
                return false;
            }

            $leg = $request->data()['selections'][0] ?? [];

            return ($leg['eventId'] ?? null) === 'sr:match:74320894'
                && ($leg['marketId'] ?? null) === '223'
                && ($leg['specifier'] ?? null) === 'hcp=7.5'
                && ($leg['outcomeId'] ?? null) === '1714';
        });
    }

    public function test_sportybet_books_basketball_winner_with_market_219(): void
    {
        $fixture = $this->basketballFixture();
        $market = PredictionMarket::query()->where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 60,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
            'data_quality' => 0.85,
        ]);
        [, $slip] = $this->slip($fixture, $prediction, 'sportybet');

        Http::fake([
            '*/api/ng/factsCenter/pcUpcomingEvents*' => Http::response([
                'bizCode' => 10000,
                'data' => [
                    'totalNum' => 1,
                    'tournaments' => [[
                        'name' => 'NBB',
                        'events' => [[
                            'eventId' => 'sr:match:74320895',
                            'homeTeamName' => 'EC Uniao Corinthians',
                            'awayTeamName' => 'Mogi das Cruzes',
                            'estimateStartTime' => $fixture->kickoff_at->getTimestampMs(),
                        ]],
                    ]],
                ],
            ]),
            '*/api/ng/orders/share' => Http::response([
                'bizCode' => 10000,
                'message' => 'Success',
                'data' => [
                    'shareCode' => 'HOOPSWIN',
                    'deadline' => now()->addDay()->getTimestampMs(),
                    'ticket' => ['selections' => [[
                        'eventId' => 'sr:match:74320895',
                        'marketId' => '219',
                        'outcomeId' => '4',
                    ]]],
                ],
            ]),
            '*/api/ng/orders/share/*' => Http::response([
                'bizCode' => 10000,
                'data' => [
                    'shareCode' => 'HOOPSWIN',
                    'deadline' => now()->addDay()->getTimestampMs(),
                    'ticket' => ['selections' => [[
                        'eventId' => 'sr:match:74320895',
                        'marketId' => '219',
                        'outcomeId' => '4',
                    ]]],
                ],
            ]),
        ]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('HOOPSWIN', $result->code);

        Http::assertSent(function (Request $request): bool {
            if (! str_ends_with($request->url(), '/orders/share')) {
                return false;
            }

            $leg = $request->data()['selections'][0] ?? [];

            return ($leg['eventId'] ?? null) === 'sr:match:74320895'
                && ($leg['marketId'] ?? null) === '219'
                && ($leg['outcomeId'] ?? null) === '4';
        });
    }

    public function test_basketball_alternate_lines_and_winner_market_are_scored(): void
    {
        $resolver = app(BookingCodeResolver::class);

        $this->assertSame(['point_spread', 'away'], $resolver->canonicalCodes('Handicap (incl. overtime) 2.5', 'Away (-2.5)'));
        $this->assertSame(-2.5, $resolver->canonicalLine('Handicap (incl. overtime) 2.5', 'Away (-2.5)'));
        $this->assertSame(9.5, $resolver->canonicalLine('Handicap (incl. overtime) -9.5', 'Away (+9.5)'));
        $this->assertSame(['total_points', 'over'], $resolver->canonicalCodes('Over/Under (incl. overtime) 223.5', 'Over 223.5'));
        $this->assertSame(223.5, $resolver->canonicalLine('Over/Under (incl. overtime) 223.5', 'Over 223.5'));
        $this->assertSame(['match_result', 'away'], $resolver->canonicalCodes('Winner (incl. overtime)', 'Away'));

        $fixture = $this->basketballFixture();
        $market = PredictionMarket::query()->where('code', 'total_points')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'over',
            'outcome_label' => 'Over 218.5',
            'probability' => 50.0,
            'line' => 218.5,
            'predicted_value' => 218.5,
            'residual_std' => 23.3904,
            'confidence' => PredictionConfidence::Medium,
            'is_recommended' => true,
        ]);

        $matcher = app(PredictionMatcher::class);

        $main = $matcher->match([
            'home' => $fixture->homeTeam->name,
            'away' => $fixture->awayTeam->name,
            'market_code' => 'total_points',
            'outcome_code' => 'over',
            'line' => 218.5,
        ]);
        $alternate = $matcher->match([
            'home' => $fixture->homeTeam->name,
            'away' => $fixture->awayTeam->name,
            'market_code' => 'total_points',
            'outcome_code' => 'over',
            'line' => 223.5,
        ]);

        $this->assertSame(50.0, (float) $main?->probability);
        $this->assertNotNull($alternate);
        $this->assertLessThan(50.0, (float) $alternate->probability);
        $this->assertSame(223.5, $alternate->line);
    }

    public function test_free_throws_and_first_half_total_lines_are_scored(): void
    {
        $resolver = app(BookingCodeResolver::class);

        $this->assertSame(
            ['total_free_throws', 'over'],
            $resolver->canonicalCodes('Total Free Throws Scored (incl. OT)', 'Over 33.5'),
        );
        $this->assertSame(
            33.5,
            $resolver->canonicalLine('Total Free Throws Scored (incl. OT)', 'Over 33.5'),
        );
        $this->assertSame(
            ['ht_total_points', 'under'],
            $resolver->canonicalCodes('1st Half - Over/Under', 'Under 91.5'),
        );
        $this->assertSame(
            91.5,
            $resolver->canonicalLine('1st Half - Over/Under', 'Under 91.5'),
        );

        $fixture = $this->basketballFixture();
        $freeThrowsMarket = PredictionMarket::query()->where('code', 'total_free_throws')->firstOrFail();
        $halfMarket = PredictionMarket::query()->where('code', 'ht_total_points')->firstOrFail();

        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $freeThrowsMarket->id,
            'outcome_code' => 'over',
            'outcome_label' => 'Over 35.5',
            'probability' => 50.0,
            'line' => 35.5,
            'predicted_value' => 35.5,
            'residual_std' => 8.0,
            'confidence' => PredictionConfidence::Medium,
            'is_recommended' => true,
        ]);
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $halfMarket->id,
            'outcome_code' => 'under',
            'outcome_label' => 'Under 90.5',
            'probability' => 50.0,
            'line' => 90.5,
            'predicted_value' => 90.5,
            'residual_std' => 10.0,
            'confidence' => PredictionConfidence::Medium,
            'is_recommended' => true,
        ]);

        $matcher = app(PredictionMatcher::class);
        $freeThrows = $matcher->match([
            'home' => $fixture->homeTeam->name,
            'away' => $fixture->awayTeam->name,
            'market_code' => 'total_free_throws',
            'outcome_code' => 'over',
            'line' => 39.5,
        ]);
        $half = $matcher->match([
            'home' => $fixture->homeTeam->name,
            'away' => $fixture->awayTeam->name,
            'market_code' => 'ht_total_points',
            'outcome_code' => 'under',
            'line' => 93.5,
        ]);

        $this->assertNotNull($freeThrows);
        $this->assertLessThan(50.0, (float) $freeThrows->probability);
        $this->assertSame(39.5, $freeThrows->line);
        $this->assertNotNull($half);
        $this->assertGreaterThan(50.0, (float) $half->probability);
        $this->assertSame(93.5, $half->line);
    }

    public function test_free_throws_and_first_half_totals_settle_from_provider_stats(): void
    {
        $fixture = $this->basketballFixture(FixtureStatus::Finished);
        $fixture->update([
            'home_score' => 88,
            'away_score' => 82,
            'ht_home_score' => 47,
            'ht_away_score' => 42,
            'kickoff_at' => now()->subHours(3),
            'external_payload' => [
                'basketball_stats' => [
                    'free_throws_made' => ['home' => 20, 'away' => 17, 'total' => 37],
                ],
            ],
        ]);

        $freeThrows = $this->prediction($fixture, 'total_free_throws', 'over', 'Over 33.5', 33.5);
        $halfTotal = $this->prediction($fixture, 'ht_total_points', 'under', 'Under 90.5', 90.5);

        app(PredictionSettlementService::class)->settleFixture($fixture->fresh(), false);

        $this->assertSame(PredictionStatus::Won, PredictionResult::where('prediction_id', $freeThrows->id)->firstOrFail()->status);
        // First-half total 47 + 42 = 89 < 90.5.
        $this->assertSame(PredictionStatus::Won, PredictionResult::where('prediction_id', $halfTotal->id)->firstOrFail()->status);
    }

    public function test_bet9ja_books_basketball_total_points_with_the_exact_bet9ja_key(): void
    {
        $fixture = $this->basketballFixture();
        $prediction = $this->prediction($fixture, 'total_points', 'under', 'Under 155.5', 155.5);
        [, $slip] = $this->slip($fixture, $prediction, 'bet9ja');

        Http::fake([
            '*/PalimpsestAjax/GetSports*' => Http::response([
                'R' => 'OK',
                'D' => ['PAL' => ['2' => ['SG' => ['43458' => [
                    'SG_DESC' => 'Brazil',
                    'G' => ['4212487' => ['G_DESC' => 'NBB', 'D' => $fixture->kickoff_at->toDateTimeString()]],
                ]]]]],
            ]),
            '*/PalimpsestAjax/GetEventsInGroup*' => Http::response([
                'R' => 'OK',
                'D' => ['E' => [[
                    'ID' => 831277262,
                    'C' => '1716',
                    'DS' => 'EC Uniao Corinthians - Mogi das Cruzes',
                    'STARTDATE' => $fixture->kickoff_at->toDateTimeString(),
                    'SGID' => 43458,
                    'SG' => 'Brazil',
                    'GN' => 'NBB',
                    'S' => 'Basketball',
                    'O' => ['B_OUN@155.5_U' => '1.85', 'B_OUN@155.5_O' => '1.86'],
                ]]],
            ]),
            '*/PalimpsestAjax/GetEvent*' => Http::response([
                'R' => 'OK',
                'D' => [
                    'ID' => 831277262,
                    'C' => '1716',
                    'DS' => 'EC Uniao Corinthians - Mogi das Cruzes',
                    'STARTDATE' => $fixture->kickoff_at->toDateTimeString(),
                    'SG' => 'Brazil',
                    'GN' => 'NBB',
                    'O' => ['B_OUN@155.5_U' => '1.85', 'B_OUN@155.5_O' => '1.86'],
                ],
            ]),
            '*/placebet/BookABetV2*' => Http::response(['status' => 1, 'data' => [['RIS' => 'HOOPS9JA']]]),
            '*/CouponAjax/GetBookABetCouponV2*' => Http::response(['R' => 'OK', 'D' => ['BTYPE' => 3]]),
        ]);

        $result = app(BettingSlipService::class)->generateCode($slip);

        $this->assertTrue($result->isConfirmed());
        $this->assertSame('HOOPS9JA', $result->code);

        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), 'BookABetV2')) {
                return false;
            }

            $payload = json_decode((string) ($request->data()['BETSLIP'] ?? '{}'), true);

            return str_contains(json_encode($payload), 'B_OUN@155.5_U');
        });
    }

    public function test_basketball_fixture_must_have_bookmaker_coverage_for_direct_codes(): void
    {
        $this->seed();

        $fixture = $this->basketballFixture();
        $fixture->update(['external_payload' => [
            'source' => 'thesportsdb',
            'odds_attempted_at' => now()->toIso8601String(),
        ]]);

        $manager = new BookmakerManager;
        $this->assertFalse($manager->supportsDirectCode($fixture->fresh(), 'team_points'));

        $fixture->update(['external_payload' => [
            'source' => 'sportybet',
            'basketball_odds' => [
                'sportybet' => [
                    'source' => 'sportybet',
                    'home_team_points_line' => 85.5,
                ],
            ],
        ]]);

        $this->assertTrue((new BookmakerManager)->supportsDirectCode($fixture->fresh(), 'team_points'));
    }

    private function basketballFixture(FixtureStatus $status = FixtureStatus::Scheduled): Fixture
    {
        $league = League::factory()->create(['name' => 'NBB', 'country' => 'Brazil', 'sport' => 'basketball']);
        $home = Team::factory()->create(['name' => 'Uniao Corinthians', 'sport' => 'basketball']);
        $away = Team::factory()->create(['name' => 'Mogi', 'sport' => 'basketball']);

        return Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'basketball',
            'status' => $status,
            'kickoff_at' => $status === FixtureStatus::Finished ? now()->subHours(3) : now()->addHours(2),
            'is_demo' => false,
        ]);
    }

    private function prediction(Fixture $fixture, string $marketCode, string $outcomeCode, string $label, float $line): Prediction
    {
        $market = PredictionMarket::query()->where('code', $marketCode)->firstOrFail();

        return Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => $outcomeCode,
            'outcome_label' => $label,
            'probability' => 60,
            'line' => $line,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
            'data_quality' => 0.85,
        ]);
    }

    private function slip(Fixture $fixture, Prediction $prediction, string $bookmaker): array
    {
        $user = User::factory()->create();
        app(SubscriptionService::class)->activate($user, Plan::where('slug', 'pro-monthly')->firstOrFail());
        $slip = app(BettingSlipService::class)->create($user, $bookmaker, [$prediction->id]);

        return [$fixture, $slip->load('selections.prediction.market', 'selections.fixture.league')];
    }
}
