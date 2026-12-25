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
use App\Services\MultiSport\SportyBetBoxingClient;
use App\Services\Prediction\FixtureFeatureBuilder;
use App\Services\Prediction\PredictionSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BoxingMarketTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_boxing_market_names_map_to_canonical_codes_and_lines(): void
    {
        $resolver = app(BookingCodeResolver::class);
        $parser = app(SlipTextParser::class);

        $this->assertSame(['fight_goes_distance', 'yes'], $resolver->canonicalCodes('Will the fight go the distance', 'Yes'));
        $this->assertSame(['fight_goes_distance', 'no'], $resolver->canonicalCodes('Will the fight go the distance', 'No'));
        $this->assertSame(['total_rounds', 'over'], $resolver->canonicalCodes('Total Rounds', 'Over 6.5'));
        $this->assertSame(6.5, $resolver->canonicalLine('Total Rounds', 'Over 6.5'));

        $selection = $parser->parse('Fighter A vs Fighter B | Will the fight go the distance | Yes')[0] ?? null;
        $this->assertSame('fight_goes_distance', $selection['market_code'] ?? null);
        $this->assertSame('yes', $selection['outcome_code'] ?? null);
    }

    public function test_boxing_over_under_slip_matches_the_round_total_market(): void
    {
        $league = League::factory()->create(['name' => 'International Matchups', 'sport' => 'boxing']);
        $home = Team::factory()->create(['name' => 'Fighter A', 'sport' => 'boxing']);
        $away = Team::factory()->create(['name' => 'Fighter B', 'sport' => 'boxing']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'boxing',
            'status' => FixtureStatus::Scheduled,
            'kickoff_at' => now()->addHours(2),
        ]);
        $market = PredictionMarket::where('code', 'total_rounds')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'over',
            'outcome_label' => 'Over 6.5',
            'probability' => 69.0,
            'line' => 6.5,
            'confidence' => PredictionConfidence::Medium,
        ]);

        $selection = app(SlipTextParser::class)->parse('Fighter A vs Fighter B | Over/Under | Over 6.5')[0] ?? null;
        $matched = app(PredictionMatcher::class)->match($selection);

        $this->assertNotNull($matched);
        $this->assertSame($prediction->id, $matched->id);
        $this->assertSame('total_rounds', $matched->market->code);
        $this->assertSame(6.5, $matched->line);
    }

    public function test_boxing_feature_builder_exposes_devigged_round_and_distance_probabilities(): void
    {
        $league = League::factory()->create(['name' => 'International Matchups', 'sport' => 'boxing']);
        $home = Team::factory()->create(['name' => 'Fighter A', 'sport' => 'boxing']);
        $away = Team::factory()->create(['name' => 'Fighter B', 'sport' => 'boxing']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'boxing',
            'status' => FixtureStatus::Scheduled,
            'kickoff_at' => now()->addHours(2),
            'external_payload' => [
                'odds' => [
                    'source' => 'sportybet',
                    'home' => 1.5,
                    'away' => 2.6,
                    'total_rounds' => ['line' => 6.5, 'over' => 1.43, 'under' => 2.69],
                    'fight_goes_distance' => ['yes' => 1.72, 'no' => 2.01],
                ],
            ],
        ]);

        $features = app(FixtureFeatureBuilder::class)->build($fixture);

        $this->assertSame(6.5, $features['market']['boxing_total_rounds_line']);
        $this->assertGreaterThan(0.6, $features['market']['boxing_total_rounds_over_probability']);
        $this->assertGreaterThan(0.5, $features['market']['boxing_goes_distance_yes_probability']);
        $this->assertTrue($features['market']['available']);
    }

    public function test_boxing_round_and_distance_markets_settle_from_fight_stats(): void
    {
        $league = League::factory()->create(['name' => 'International Matchups', 'sport' => 'boxing']);
        $home = Team::factory()->create(['name' => 'Fighter A', 'sport' => 'boxing']);
        $away = Team::factory()->create(['name' => 'Fighter B', 'sport' => 'boxing']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'boxing',
            'status' => FixtureStatus::Finished,
            'home_score' => 1,
            'away_score' => 0,
            'kickoff_at' => now()->subHours(3),
            'external_payload' => [
                'boxing_stats' => [
                    'total_rounds' => 8,
                    'went_distance' => false,
                ],
            ],
        ]);
        $rows = [
            ['total_rounds', 'over', 'Over 6.5', 6.5, 'won'],
            ['fight_goes_distance', 'no', 'No', null, 'won'],
            ['fight_goes_distance', 'yes', 'Yes', null, 'lost'],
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

    public function test_sportybet_boxing_event_odds_include_rounds_and_distance(): void
    {
        Http::fake([
            '*/api/gh/factsCenter/event*' => Http::response([
                'bizCode' => 10000,
                'data' => [
                    'markets' => [
                        ['id' => '186', 'desc' => 'Winner', 'outcomes' => [
                            ['id' => '4', 'desc' => 'Home', 'odds' => 1.33],
                            ['id' => '5', 'desc' => 'Away', 'odds' => 3.14],
                        ]],
                        ['id' => '18', 'desc' => 'Over/Under', 'specifier' => 'total=6.5', 'outcomes' => [
                            ['id' => '12', 'desc' => 'Over 6.5', 'odds' => 1.43],
                            ['id' => '13', 'desc' => 'Under 6.5', 'odds' => 2.69],
                        ]],
                        ['id' => '911', 'desc' => 'Will the fight go the distance', 'outcomes' => [
                            ['id' => '74', 'desc' => 'Yes', 'odds' => 1.72],
                            ['id' => '76', 'desc' => 'No', 'odds' => 2.01],
                        ]],
                    ],
                ],
            ]),
        ]);

        $odds = (new SportyBetBoxingClient)->eventOdds('sr:match:76448634');

        $this->assertNotNull($odds);
        $this->assertSame(1.33, $odds['home']);
        $this->assertSame(3.14, $odds['away']);
        $this->assertSame(['line' => 6.5, 'over' => 1.43, 'under' => 2.69], $odds['total_rounds']);
        $this->assertSame(['yes' => 1.72, 'no' => 2.01], $odds['fight_goes_distance']);
    }
}
