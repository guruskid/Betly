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
use App\Services\Bookmakers\PredictionMatcher;
use App\Services\Bookmakers\SlipTextParser;
use App\Services\MultiSport\SportyBetIceHockeyClient;
use App\Services\Prediction\PredictionSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IceHockeyMarketTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_hockey_market_names_map_to_canonical_codes_and_lines(): void
    {
        $resolver = app(BookingCodeResolver::class);
        $parser = app(SlipTextParser::class);

        $this->assertSame(['match_result', 'away'], $resolver->canonicalCodes('Winner (incl. overtime and penalties)', 'Away'));
        $this->assertSame(['double_chance', 'home_or_away'], $resolver->canonicalCodes('Double Chance', 'Home or Away'));
        $this->assertSame(
            ['home_team_goals', 'over'],
            $resolver->canonicalSelectionCodes('Amur Khabarovsk Over/Under', 'Over 1.5', 'Amur Khabarovsk', 'Admiral Vladivostok'),
        );
        $this->assertSame(1.5, $resolver->canonicalLine('Amur Khabarovsk Over/Under', 'Over 1.5'));

        $selection = $parser->parse('Amur Khabarovsk vs Admiral Vladivostok | Amur Khabarovsk Over/Under | Over 1.5')[0] ?? null;
        $this->assertSame('home_team_goals', $selection['market_code'] ?? null);
        $this->assertSame('over', $selection['outcome_code'] ?? null);
        $this->assertSame(1.5, $selection['line'] ?? null);
    }

    public function test_hockey_team_total_matches_the_slip_line(): void
    {
        $league = League::factory()->create(['name' => 'KHL', 'sport' => 'ice_hockey']);
        $home = Team::factory()->create(['name' => 'Amur Khabarovsk', 'sport' => 'ice_hockey']);
        $away = Team::factory()->create(['name' => 'Admiral Vladivostok', 'sport' => 'ice_hockey']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'ice_hockey',
            'status' => FixtureStatus::Scheduled,
            'kickoff_at' => now()->addHours(2),
        ]);
        $market = PredictionMarket::where('code', 'home_team_goals')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'over',
            'outcome_label' => 'Over 2.5',
            'probability' => 57.0,
            'line' => 2.5,
            'predicted_value' => 2.97,
            'residual_std' => 1.723,
            'confidence' => PredictionConfidence::Medium,
        ]);

        $selection = app(SlipTextParser::class)->parse('Amur Khabarovsk vs Admiral Vladivostok | Amur Khabarovsk Over/Under | Over 1.5')[0] ?? null;
        $matched = app(PredictionMatcher::class)->match($selection);

        $this->assertNotNull($matched);
        $this->assertSame($prediction->id, $matched->id);
        $this->assertSame(1.5, $matched->line);
        $this->assertGreaterThan(75.0, (float) $matched->probability);
    }

    public function test_hockey_double_chance_settles_on_regulation_time(): void
    {
        $league = League::factory()->create(['name' => 'KHL', 'sport' => 'ice_hockey']);
        $home = Team::factory()->create(['name' => 'Amur Khabarovsk', 'sport' => 'ice_hockey']);
        $away = Team::factory()->create(['name' => 'Admiral Vladivostok', 'sport' => 'ice_hockey']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'ice_hockey',
            'status' => FixtureStatus::Finished,
            'home_score' => 2,
            'away_score' => 1,
            'kickoff_at' => now()->subHours(3),
            'external_payload' => [
                'hockey_stats' => [
                    'regulation_home' => 1,
                    'regulation_away' => 1,
                ],
            ],
        ]);
        $market = PredictionMarket::where('code', 'double_chance')->firstOrFail();
        $drawOrAway = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'draw_or_away',
            'outcome_label' => 'Draw or Away',
            'probability' => 55,
        ]);
        $homeOrAway = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home_or_away',
            'outcome_label' => 'Home or Away',
            'probability' => 55,
        ]);

        app(PredictionSettlementService::class)->settleFixture($fixture);

        $this->assertSame(PredictionStatus::Won, PredictionResult::where('prediction_id', $drawOrAway->id)->firstOrFail()->status);
        $this->assertSame(PredictionStatus::Lost, PredictionResult::where('prediction_id', $homeOrAway->id)->firstOrFail()->status);
    }

    public function test_sportybet_ice_hockey_feed_and_results_normalize(): void
    {
        Http::fake([
            '*/api/ng/factsCenter/pcUpcomingEvents*' => Http::response([
                'bizCode' => 10000,
                'data' => [
                    'totalNum' => 1,
                    'tournaments' => [[
                        'id' => 'sr:tournament:268',
                        'name' => 'KHL',
                        'events' => [[
                            'eventId' => 'sr:match:72166876',
                            'homeTeamName' => 'Shanghai Dragons',
                            'awayTeamName' => 'HC Dynamo Moscow',
                            'estimateStartTime' => now()->addHours(2)->getTimestampMs(),
                            'matchStatus' => 'Not start',
                            'sport' => ['category' => [
                                'name' => 'Russia',
                                'tournament' => ['id' => 'sr:tournament:268', 'name' => 'KHL'],
                            ]],
                        ]],
                    ]],
                ],
            ]),
            '*/api/ng/factsCenter/eventResultList*' => Http::response([
                'bizCode' => 10000,
                'data' => [
                    'totalNum' => 1,
                    'tournaments' => [[
                        'id' => 'sr:tournament:35769',
                        'name' => 'WHL, Women',
                        'events' => [[
                            'eventId' => 'sr:match:74327024',
                            'homeTeamName' => 'Biryusa Krasnoyarsk',
                            'awayTeamName' => 'Agidel UFA',
                            'estimateStartTime' => now()->subDay()->getTimestampMs(),
                            'status' => 4,
                            'matchStatus' => 'Ended',
                            'setScore' => '1:2',
                            'gameScore' => ['1:1', '0:0', '0:1'],
                            'sport' => ['category' => [
                                'name' => 'Russia',
                                'tournament' => ['id' => 'sr:tournament:35769', 'name' => 'WHL, Women'],
                            ]],
                        ]],
                    ]],
                ],
            ]),
        ]);

        $client = new SportyBetIceHockeyClient;
        $upcoming = $client->upcomingEvents(24);
        $results = $client->resultsForDate(now()->subDay());

        $this->assertCount(1, $upcoming);
        $this->assertSame('ice_hockey', $upcoming[0]['sport']);
        $this->assertSame('KHL', $upcoming[0]['league']['name']);
        $this->assertSame('sportybet:ice_hockey:72166876', $upcoming[0]['provider_id']);

        $this->assertCount(1, $results);
        $this->assertSame('finished', $results[0]['status']);
        $this->assertSame(1, $results[0]['home_score']);
        $this->assertSame(2, $results[0]['away_score']);
        $this->assertSame(1, $results[0]['raw']['hockey_stats']['regulation_home']);
        $this->assertSame(2, $results[0]['raw']['hockey_stats']['regulation_away']);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'pcUpcomingEvents')
            && ($request->data()['sportId'] ?? null) === 'sr:sport:4');
    }
}
