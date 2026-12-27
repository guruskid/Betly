<?php

namespace Tests\Feature;

use App\Enums\PredictionConfidence;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MarketOddsSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_upcoming_fixtures_are_enriched_with_bookmaker_odds(): void
    {
        $this->seed();

        $league = League::factory()->create(['name' => 'Premier League', 'country' => 'England']);
        $home = Team::factory()->create(['name' => 'Liverpool']);
        $away = Team::factory()->create(['name' => 'Leeds United']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->addDay(),
            'is_demo' => false,
        ]);

        Http::fake([
            '*/PalimpsestAjax/GetSports*' => Http::response([
                'R' => 'OK',
                'D' => ['PAL' => ['1' => ['SG' => ['11058' => [
                    'SG_DESC' => 'England',
                    'G' => ['170880' => ['G_DESC' => 'Premier League', 'D' => $fixture->kickoff_at->toDateTimeString()]],
                ]]]]],
            ]),
            '*/PalimpsestAjax/GetEventsInGroup*' => Http::response([
                'R' => 'OK',
                'D' => ['E' => [[
                    'ID' => 123456,
                    'C' => '3456',
                    'DS' => 'Liverpool - Leeds United',
                    'STARTDATE' => $fixture->kickoff_at->toDateTimeString(),
                    'SG' => 'England',
                    'GN' => 'Premier League',
                    'O' => ['S_1X2_1' => '1.8', 'S_1X2_X' => '3.7', 'S_1X2_2' => '4.4'],
                ]]],
            ]),
            '*/PalimpsestAjax/GetEvent*' => Http::response([
                'R' => 'OK',
                'D' => [
                    'ID' => 123456,
                    'O' => [
                        'S_1X2_1' => '1.80',
                        'S_1X2_X' => '3.70',
                        'S_1X2_2' => '4.40',
                        'S_DC_1X' => '1.25',
                        'S_DNB_1' => '1.42',
                        'S_GGNG_Y' => '1.90',
                        'S_OU@0.5_O' => '1.05',
                        'S_OU@0.5_U' => '9.50',
                        'S_OU@2.5_O' => '1.72',
                        'S_OU@2.5_U' => '2.10',
                        'S_OU1T@2.5_U' => '1.12',
                    ],
                ],
            ]),
        ]);

        $this->artisan('betly:sync-market-odds', ['--days' => 2, '--limit' => 10])->assertExitCode(0);

        $odds = $fixture->fresh()->external_payload['odds'] ?? null;

        $this->assertIsArray($odds);
        $this->assertSame(1.8, $odds['home']);
        $this->assertSame(3.7, $odds['draw']);
        $this->assertSame(4.4, $odds['away']);
        $this->assertSame(1.72, $odds['over_2_5']);
        $this->assertSame('bet9ja', $odds['source']);
        $this->assertSame(1.25, $odds['markets']['double_chance']['home_or_draw']);
        $this->assertSame(1.42, $odds['markets']['draw_no_bet']['home_dnb']);
        $this->assertSame(1.9, $odds['markets']['btts']['yes']);
        $this->assertSame(1.72, $odds['markets']['over_under_2_5']['over_2_5']);
        $this->assertSame(1.05, $odds['over_0_5']);
        $this->assertSame(9.50, $odds['under_0_5']);
        $this->assertSame(1.05, $odds['markets']['over_under_0_5']['over_0_5']);
        $this->assertSame(1.12, $odds['markets']['ht_over_under_2_5']['under_2_5']);
    }

    public function test_sportybet_crawl_records_every_market_from_the_event_detail(): void
    {
        $this->seed();

        $league = League::factory()->create(['name' => 'Premier League', 'country' => 'England']);
        $home = Team::factory()->create(['name' => 'Aston Villa']);
        $away = Team::factory()->create(['name' => 'Leeds United']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => now()->addDay(),
            'is_demo' => false,
        ]);

        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 55.0,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
            'odds' => null,
        ]);

        Http::fake([
            '*/api/ng/factsCenter/pcUpcomingEvents*' => Http::response([
                'bizCode' => 10000,
                'data' => [
                    'totalNum' => 1,
                    'tournaments' => [[
                        'events' => [[
                            'eventId' => 'sr:match:999001',
                            'homeTeamName' => 'Aston Villa',
                            'awayTeamName' => 'Leeds United',
                            'estimateStartTime' => $fixture->kickoff_at->getTimestampMs(),
                            'markets' => [['id' => '1']],
                        ]],
                    ]],
                ],
            ]),
            '*/api/ng/factsCenter/event*' => Http::response([
                'bizCode' => 10000,
                'data' => [
                    'eventId' => 'sr:match:999001',
                    'markets' => [
                        [
                            'id' => '1',
                            'specifier' => null,
                            'outcomes' => [
                                ['id' => '1', 'odds' => '2.26', 'isActive' => 1],
                                ['id' => '2', 'odds' => '3.55', 'isActive' => 1],
                                ['id' => '3', 'odds' => '3.30', 'isActive' => 1],
                            ],
                        ],
                        [
                            'id' => '10',
                            'specifier' => null,
                            'outcomes' => [
                                ['id' => '9', 'odds' => '1.35', 'isActive' => 1],
                                ['id' => '10', 'odds' => '1.31', 'isActive' => 1],
                                ['id' => '11', 'odds' => '1.68', 'isActive' => 1],
                            ],
                        ],
                        [
                            'id' => '29',
                            'specifier' => null,
                            'outcomes' => [
                                ['id' => '74', 'odds' => '1.71', 'isActive' => 1],
                                ['id' => '76', 'odds' => '2.12', 'isActive' => 1],
                            ],
                        ],
                        [
                            'id' => '18',
                            'specifier' => 'total=2.5',
                            'outcomes' => [
                                ['id' => '12', 'odds' => '1.89', 'isActive' => 1],
                                ['id' => '13', 'odds' => '1.90', 'isActive' => 1],
                            ],
                        ],
                        [
                            'id' => '68',
                            'specifier' => 'total=1.5',
                            'outcomes' => [
                                ['id' => '12', 'odds' => '2.20', 'isActive' => 1],
                                ['id' => '13', 'odds' => '1.58', 'isActive' => 1],
                            ],
                        ],
                        [
                            'id' => '60',
                            'specifier' => null,
                            'outcomes' => [
                                ['id' => '1', 'odds' => '2.75', 'isActive' => 1],
                                ['id' => '2', 'odds' => '2.10', 'isActive' => 1],
                                ['id' => '3', 'odds' => '4.60', 'isActive' => 1],
                            ],
                        ],
                        [
                            'id' => '31',
                            'specifier' => null,
                            'outcomes' => [
                                ['id' => '74', 'odds' => '2.40', 'isActive' => 1],
                                ['id' => '76', 'odds' => '1.55', 'isActive' => 1],
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $this->artisan('betly:sync-market-odds', ['--days' => 2, '--limit' => 10])->assertExitCode(0);

        $sportybet = data_get($fixture->fresh()->external_payload, 'odds_bookmakers.sportybet');

        $this->assertIsArray($sportybet);
        $this->assertSame(2.26, $sportybet['markets']['match_result']['home']);
        $this->assertSame(1.68, $sportybet['markets']['double_chance']['draw_or_away']);
        $this->assertSame(1.71, $sportybet['markets']['btts']['yes']);
        $this->assertSame(1.89, $sportybet['markets']['over_under_2_5']['over_2_5']);
        $this->assertSame(1.58, $sportybet['markets']['ht_over_under_1_5']['under_1_5']);
        $this->assertSame(2.10, $sportybet['markets']['ht_result']['draw']);
        $this->assertSame(1.55, $sportybet['markets']['home_clean_sheet']['no']);
        $this->assertSame(1.89, $sportybet['over_2_5']);
        $this->assertSame(1.90, $sportybet['under_2_5']);

        $prediction->refresh();
        $this->assertEqualsWithDelta(2.26, (float) $prediction->odds, 0.001);
        $this->assertEqualsWithDelta(44.25, (float) $prediction->implied_probability, 0.01);
        $this->assertEqualsWithDelta(10.75, (float) $prediction->value_edge, 0.01);

        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'pcUpcomingEvents')
            && str_contains($request->url(), 'option=2'));
    }
}
