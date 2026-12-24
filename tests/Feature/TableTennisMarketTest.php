<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Enums\PredictionConfidence;
use App\Enums\PredictionStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\PredictionResult;
use App\Models\Team;
use App\Services\Bookmakers\BookingCodeResolver;
use App\Services\MultiSport\SportyBetTableTennisClient;
use App\Services\Prediction\FixtureFeatureBuilder;
use App\Services\Prediction\PredictionSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TableTennisMarketTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_table_tennis_bookmaker_markets_map_to_canonical_codes_and_lines(): void
    {
        $resolver = app(BookingCodeResolver::class);

        $this->assertSame(['match_result', 'home'], $resolver->canonicalCodes('Winner', 'Home'));
        $this->assertSame(['match_result', 'away'], $resolver->canonicalCodes('Winner', 'Away'));
        $this->assertSame(['total_points', 'under'], $resolver->canonicalCodes('Total points', 'Under 77.5'));
        $this->assertSame(77.5, $resolver->canonicalLine('Total points', 'Under 77.5'));
        $this->assertSame(['point_spread', 'home'], $resolver->canonicalCodes('Point handicap', 'Home (+2.5)'));
        $this->assertSame(-2.5, $resolver->canonicalLine('Point handicap', 'Home (+2.5)'));
        $this->assertSame(['point_spread', 'away'], $resolver->canonicalCodes('Point handicap', 'Away (-2.5)'));
        $this->assertSame(-2.5, $resolver->canonicalLine('Point handicap', 'Away (-2.5)'));
        $this->assertSame(['first_game_total_points', 'under'], $resolver->canonicalCodes('1st game - total points', 'Under 19.5'));
        $this->assertSame(19.5, $resolver->canonicalLine('1st game - total points', 'Under 19.5'));
    }

    public function test_feature_builder_exposes_table_tennis_rally_rates_and_league_average(): void
    {
        $league = League::factory()->create(['name' => 'Setka Cup', 'sport' => 'table_tennis']);
        $home = Team::factory()->create(['name' => 'Bohdan Chaikovskyi', 'sport' => 'table_tennis']);
        $away = Team::factory()->create(['name' => 'Viktor Slozka', 'sport' => 'table_tennis']);

        foreach (range(1, 10) as $index) {
            Fixture::factory()->create([
                'league_id' => $league->id,
                'home_team_id' => $home->id,
                'away_team_id' => $away->id,
                'sport' => 'table_tennis',
                'status' => FixtureStatus::Finished,
                'home_score' => 3,
                'away_score' => 1,
                'kickoff_at' => now()->subDays(12 - $index),
                'external_payload' => [
                    'table_tennis_stats' => [
                        'total_points' => 75,
                        'home_points' => 42,
                        'away_points' => 33,
                        'point_margin' => 9,
                    ],
                ],
            ]);
        }

        $upcoming = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'table_tennis',
            'status' => FixtureStatus::Scheduled,
            'kickoff_at' => now()->addHours(2),
        ]);

        $features = app(FixtureFeatureBuilder::class)->build($upcoming);

        $this->assertSame(420.0, (float) $features['home']['rally_points_for']);
        $this->assertSame(330.0, (float) $features['home']['rally_points_against']);
        $this->assertSame(10, $features['home']['rally_matches']);
        $this->assertSame(330.0, (float) $features['away']['rally_points_for']);
        $this->assertSame(420.0, (float) $features['away']['rally_points_against']);
        $this->assertSame(75.0, (float) $features['league']['avg_total_table_tennis_points']);
    }

    public function test_table_tennis_markets_settle_on_sets_and_rally_points(): void
    {
        $league = League::factory()->create(['name' => 'Setka Cup', 'sport' => 'table_tennis']);
        $home = Team::factory()->create(['name' => 'Bohdan Chaikovskyi', 'sport' => 'table_tennis']);
        $away = Team::factory()->create(['name' => 'Viktor Slozka', 'sport' => 'table_tennis']);

        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'table_tennis',
            'status' => FixtureStatus::Finished,
            'home_score' => 3,
            'away_score' => 1,
            'kickoff_at' => now()->subHours(3),
            'external_payload' => [
                'table_tennis_stats' => [
                    'total_points' => 75,
                    'home_points' => 42,
                    'away_points' => 33,
                    'point_margin' => 9,
                    'home_set_points' => [11, 13, 11, 11],
                    'away_set_points' => [7, 11, 9, 5],
                ],
            ],
        ]);

        $winner = $this->prediction($fixture, 'match_result', 'home', 'Home Win', null);
        $total = $this->prediction($fixture, 'total_points', 'over', 'Over 74.5', 74.5);
        $spread = $this->prediction($fixture, 'point_spread', 'home', 'Home +2.5', -2.5);
        $firstGame = $this->prediction($fixture, 'first_game_total_points', 'under', 'Under 19.5', 19.5);

        app(PredictionSettlementService::class)->settleFixture($fixture->fresh(), false);

        $this->assertSame(PredictionStatus::Won, PredictionResult::where('prediction_id', $winner->id)->firstOrFail()->status);
        $this->assertSame(PredictionStatus::Won, PredictionResult::where('prediction_id', $total->id)->firstOrFail()->status);
        // Home won the rally point count 42-33 (margin 9): Home +2.5 covers.
        $this->assertSame(PredictionStatus::Won, PredictionResult::where('prediction_id', $spread->id)->firstOrFail()->status);
        // First game points 11 + 7 = 18 < 19.5: Under wins.
        $this->assertSame(PredictionStatus::Won, PredictionResult::where('prediction_id', $firstGame->id)->firstOrFail()->status);
    }

    public function test_sportybet_table_tennis_feed_normalizes_events(): void
    {
        Http::fake([
            '*/api/ng/factsCenter/pcUpcomingEvents*' => Http::response([
                'bizCode' => 10000,
                'data' => [
                    'totalNum' => 1,
                    'tournaments' => [[
                        'id' => 'sr:tournament:test',
                        'name' => 'Setka Cup',
                        'events' => [[
                            'eventId' => 'sr:match:TT12345',
                            'homeTeamName' => 'Chaikovskyi, Bohdan',
                            'awayTeamName' => 'Slozka, Viktor',
                            'estimateStartTime' => now()->addHour()->getTimestampMs(),
                            'matchStatus' => 'Not start',
                            'sport' => [
                                'category' => [
                                    'name' => 'Ukraine',
                                    'tournament' => ['id' => 'sr:tournament:test', 'name' => 'Setka Cup'],
                                ],
                            ],
                        ]],
                    ]],
                ],
            ]),
        ]);

        $rows = (new SportyBetTableTennisClient)->upcomingEvents(24);

        $this->assertCount(1, $rows);
        $this->assertSame('table_tennis', $rows[0]['sport']);
        $this->assertSame('Setka Cup', $rows[0]['league']['name']);
        $this->assertSame('sportybet:table_tennis:TT12345', $rows[0]['provider_id']);
        $this->assertStringStartsWith('tttotals:player:', $rows[0]['home']['provider_id']);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'pcUpcomingEvents')
            && ($request->data()['sportId'] ?? null) === 'sr:sport:20');
    }

    public function test_table_tennis_history_import_parses_match_pages_and_set_scores(): void
    {
        $row = '<div class="border-b border-gray-100 dark:border-gray-700 last:border-0 py-3">'
            .'<p class="text-sm font-medium">3-1</p><p class="text-xs font-medium">Bohdan Chaikovskyi</p>'
            .'<p class="text-sm font-semibold">75<!-- --> pts</p><p class="text-xs">12/24/26, 2:05 AM</p>'
            .'<div class="bg-white dark:bg-gray-900 px-3 py-1.5 text-xs truncate font-bold">Bohdan Chaikovskyi</div>'
            .'<div class="py-1.5 text-center text-sm font-bold tabular-nums">11</div>'
            .'<div class="py-1.5 text-center text-sm font-bold tabular-nums">12</div>'
            .'<div class="py-1.5 text-center text-sm font-bold tabular-nums">11</div>'
            .'<div class="py-1.5 text-center text-sm font-bold tabular-nums">11</div>'
            .'<div class="bg-white dark:bg-gray-900 px-3 py-1.5 text-xs truncate font-medium">Viktor Slozka</div>'
            .'<div class="py-1.5 text-center text-sm font-bold tabular-nums">9</div>'
            .'<div class="py-1.5 text-center text-sm font-bold tabular-nums">10</div>'
            .'<div class="py-1.5 text-center text-sm font-bold tabular-nums">6</div>'
            .'<div class="py-1.5 text-center text-sm font-bold tabular-nums">5</div>'
            .'</div>';
        $html = '<a href="/leagues/setka-cup" data-discover="true">Setka Cup</a>'.$row.'</div>';

        Http::fake([
            'https://tabletennistotals.com/sitemaps/matches-1.xml' => Http::response(
                '<urlset><url><loc>https://tabletennistotals.com/match/test-player-test-other</loc></url></urlset>',
            ),
            'https://tabletennistotals.com/match/test-player-test-other' => Http::response($html),
        ]);

        $this->artisan('betly:import-table-tennis-history', ['--pages' => 1, '--sleep' => 0])
            ->assertExitCode(0);

        $fixture = Fixture::query()->where('sport', 'table_tennis')->with(['league', 'homeTeam', 'awayTeam'])->firstOrFail();

        $this->assertSame('Setka Cup', $fixture->league->name);
        $this->assertSame(3, $fixture->home_score);
        $this->assertSame(1, $fixture->away_score);
        $this->assertSame('Bohdan Chaikovskyi', $fixture->homeTeam->name);
        $this->assertSame('Viktor Slozka', $fixture->awayTeam->name);
        $this->assertSame(75, (int) data_get($fixture->external_payload, 'table_tennis_stats.total_points'));
        $this->assertSame(45, (int) data_get($fixture->external_payload, 'table_tennis_stats.home_points'));
        $this->assertSame(30, (int) data_get($fixture->external_payload, 'table_tennis_stats.away_points'));
    }

    private function prediction(Fixture $fixture, string $marketCode, string $outcomeCode, string $label, ?float $line): Prediction
    {
        $market = PredictionMarket::query()->where('code', $marketCode)->firstOrFail();

        return Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => $outcomeCode,
            'outcome_label' => $label,
            'probability' => 58,
            'line' => $line,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);
    }
}
