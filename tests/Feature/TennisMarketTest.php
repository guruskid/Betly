<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Enums\PredictionConfidence;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\PredictionResult;
use App\Models\Team;
use App\Services\Bookmakers\BookingCodeResolver;
use App\Services\Bookmakers\PredictionMatcher;
use App\Services\Bookmakers\SlipTextParser;
use App\Services\MultiSport\SportyBetTennisClient;
use App\Services\Prediction\FixtureFeatureBuilder;
use App\Services\Prediction\PredictionSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TennisMarketTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_sportybet_tennis_event_odds_prefer_the_prematch_winner_market(): void
    {
        Http::fake([
            '*/api/ng/factsCenter/event*' => Http::response([
                'bizCode' => 10000,
                'data' => [
                    'markets' => [
                        ['id' => '186', 'product' => 1, 'status' => 1, 'desc' => 'Winner', 'outcomes' => [
                            ['id' => '4', 'desc' => 'Home', 'odds' => '1.85', 'isActive' => 1],
                            ['id' => '5', 'desc' => 'Away', 'odds' => '1.85', 'isActive' => 1],
                        ]],
                        ['id' => '186', 'product' => 3, 'status' => 0, 'desc' => 'Winner', 'outcomes' => [
                            ['id' => '4', 'desc' => 'Home', 'odds' => '4.75', 'isActive' => 1],
                            ['id' => '5', 'desc' => 'Away', 'odds' => '1.15', 'isActive' => 1],
                        ]],
                    ],
                ],
            ]),
        ]);

        $odds = app(SportyBetTennisClient::class)->eventOdds('sr:match:111111114844549');

        $this->assertNotNull($odds);
        $this->assertSame('sportybet', $odds['source']);
        $this->assertSame(4.75, $odds['home']);
        $this->assertSame(1.15, $odds['away']);
    }

    public function test_tennis_feature_builder_exposes_the_match_winner_market_prior(): void
    {
        $league = League::factory()->create(['name' => 'ITF M15 Bali', 'sport' => 'tennis']);
        $home = Team::factory()->create(['name' => 'Player A', 'sport' => 'tennis']);
        $away = Team::factory()->create(['name' => 'Player B', 'sport' => 'tennis']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'tennis',
            'status' => FixtureStatus::Scheduled,
            'kickoff_at' => now()->addHours(2),
            'external_payload' => [
                'odds' => ['source' => 'sportybet', 'home' => 1.5, 'away' => 2.5],
            ],
        ]);

        $features = app(FixtureFeatureBuilder::class)->build($fixture);

        $this->assertTrue($features['market']['available']);
        $this->assertGreaterThan(0.5, $features['market']['home_probability']);
        $this->assertSame(
            1.0,
            round($features['market']['home_probability'] + $features['market']['away_probability'], 4),
        );
    }

    public function test_tennis_markets_map_to_canonical_codes_and_lines(): void
    {
        $resolver = app(BookingCodeResolver::class);
        $parser = app(SlipTextParser::class);

        $this->assertSame(['set_winner', 'home'], $resolver->canonicalCodes('1st set - winner', 'Home'));
        $this->assertSame(['correct_score', '2_1'], $resolver->canonicalCodes('Correct Score', '2:1'));
        $this->assertSame(['total_games', 'over'], $resolver->canonicalCodes('Total Games', 'Over 22.5'));
        $this->assertSame(22.5, $resolver->canonicalLine('Total Games', 'Over 22.5'));
        $this->assertSame(['total_sets', 'under'], $resolver->canonicalCodes('Total Sets', 'Under 2.5'));
        $this->assertSame(2.5, $resolver->canonicalLine('Total Sets', 'Under 2.5'));
        $this->assertSame(['game_handicap', 'home'], $resolver->canonicalCodes('Game Handicap', 'Home (-3.5)'));
        $this->assertSame(3.5, $resolver->canonicalLine('Game Handicap', 'Home (-3.5)'));

        $selection = $parser->parse('Player A vs Player B | Total Games | Over 22.5')[0] ?? null;
        $this->assertSame('total_games', $selection['market_code'] ?? null);
        $this->assertSame('over', $selection['outcome_code'] ?? null);
        $this->assertSame(22.5, $selection['line'] ?? null);
    }

    public function test_tennis_feature_builder_sends_round_and_tournament_context(): void
    {
        $league = League::factory()->create(['name' => 'ATP Tour', 'sport' => 'tennis']);
        $home = Team::factory()->create(['name' => 'Player A', 'sport' => 'tennis']);
        $away = Team::factory()->create(['name' => 'Player B', 'sport' => 'tennis']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'tennis',
            'round' => "Wimbledon · Men's Singles",
            'status' => FixtureStatus::Scheduled,
            'kickoff_at' => now()->addHours(2),
            'external_payload' => ['tournament' => 'Wimbledon'],
        ]);

        $features = app(FixtureFeatureBuilder::class)->build($fixture);

        $this->assertSame("Wimbledon · Men's Singles", $features['fixture']['round']);
        $this->assertSame('Wimbledon', $features['fixture']['tournament']);
    }

    public function test_tennis_total_games_matches_the_slip_line(): void
    {
        $league = League::factory()->create(['name' => 'ATP Tour', 'sport' => 'tennis']);
        $home = Team::factory()->create(['name' => 'Player A', 'sport' => 'tennis']);
        $away = Team::factory()->create(['name' => 'Player B', 'sport' => 'tennis']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'tennis',
            'status' => FixtureStatus::Scheduled,
            'kickoff_at' => now()->addHours(2),
        ]);
        $market = PredictionMarket::where('code', 'total_games')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'over',
            'outcome_label' => 'Over 21.5',
            'probability' => 55.0,
            'line' => 21.5,
            'predicted_value' => 23.0,
            'residual_std' => 3.0,
            'confidence' => PredictionConfidence::Medium,
        ]);

        $selection = app(SlipTextParser::class)->parse('Player A vs Player B | Total Games | Over 23.5')[0] ?? null;
        $matched = app(PredictionMatcher::class)->match($selection);

        $this->assertNotNull($matched);
        $this->assertSame($prediction->id, $matched->id);
        $this->assertSame(23.5, $matched->line);
        $this->assertLessThan(55.0, (float) $matched->probability);
    }

    public function test_tennis_derived_markets_settle_from_sets_and_games(): void
    {
        $league = League::factory()->create(['name' => 'ATP Tour', 'sport' => 'tennis']);
        $home = Team::factory()->create(['name' => 'Player A', 'sport' => 'tennis']);
        $away = Team::factory()->create(['name' => 'Player B', 'sport' => 'tennis']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'tennis',
            'status' => FixtureStatus::Finished,
            'home_score' => 2,
            'away_score' => 1,
            'kickoff_at' => now()->subHours(3),
            'external_payload' => [
                'tennis_stats' => [
                    'set_scores' => [[6, 4], [3, 6], [7, 5]],
                    'home_games' => 16,
                    'away_games' => 15,
                    'total_games' => 31,
                ],
            ],
        ]);
        $rows = [
            ['set_winner', 'home', 'Home', null, 'won'],
            ['correct_score', '2_1', '2-1', null, 'won'],
            ['total_sets', 'over', 'Over 2.5', 2.5, 'won'],
            ['total_games', 'over', 'Over 30.5', 30.5, 'won'],
            ['game_handicap', 'home', 'Home -0.5', 0.5, 'won'],
        ];
        $predictions = collect($rows)->map(function (array $row) use ($fixture): Prediction {
            $market = PredictionMarket::where('code', $row[0])->firstOrFail();

            return Prediction::factory()->create([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'outcome_code' => $row[1],
                'outcome_label' => $row[2],
                'line' => $row[3],
                'probability' => 60,
            ]);
        });

        app(PredictionSettlementService::class)->settleFixture($fixture);

        foreach ($rows as $index => $row) {
            $this->assertSame(
                $row[4],
                PredictionResult::where('prediction_id', $predictions[$index]->id)->firstOrFail()->status->value,
            );
        }
    }
}
