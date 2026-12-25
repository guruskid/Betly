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
use App\Services\Prediction\PredictionSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RugbyMarketTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_rugby_market_names_map_to_canonical_codes_and_lines(): void
    {
        $resolver = app(BookingCodeResolver::class);
        $parser = app(SlipTextParser::class);

        $this->assertSame(['double_chance', 'home_or_away'], $resolver->canonicalCodes('Double Chance', 'Home or Away'));
        $this->assertSame(['draw_no_bet', 'home_dnb'], $resolver->canonicalCodes('Draw No Bet', 'Home'));
        $this->assertSame(['handicap', 'home'], $resolver->canonicalCodes('Handicap', 'Home (-7.5)'));
        $this->assertSame(7.5, $resolver->canonicalLine('Handicap', 'Home (-7.5)'));
        $this->assertSame(['total_points', 'over'], $resolver->canonicalCodes('Total Points', 'Over 45.5'));
        $this->assertSame(45.5, $resolver->canonicalLine('Total Points', 'Over 45.5'));
        $this->assertSame(['team_points', 'over'], $resolver->canonicalCodes('Home Team Over/Under', 'Over 24.5'));
        $this->assertSame(24.5, $resolver->canonicalLine('Home Team Over/Under', 'Over 24.5'));

        $selection = $parser->parse('Team A vs Team B | Handicap | Home (-7.5)')[0] ?? null;
        $this->assertSame('handicap', $selection['market_code'] ?? null);
        $this->assertSame('home', $selection['outcome_code'] ?? null);
        $this->assertSame(7.5, $selection['line'] ?? null);
    }

    public function test_rugby_handicap_matches_the_slip_line(): void
    {
        $league = League::factory()->create(['name' => 'United Rugby Championship', 'sport' => 'rugby']);
        $home = Team::factory()->create(['name' => 'Team A', 'sport' => 'rugby']);
        $away = Team::factory()->create(['name' => 'Team B', 'sport' => 'rugby']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'rugby',
            'status' => FixtureStatus::Scheduled,
            'kickoff_at' => now()->addHours(2),
        ]);
        $market = PredictionMarket::where('code', 'handicap')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home -7.5',
            'probability' => 52.0,
            'line' => 7.5,
            'predicted_value' => 8.2,
            'residual_std' => 12.0,
            'confidence' => PredictionConfidence::Medium,
        ]);

        $selection = app(SlipTextParser::class)->parse('Team A vs Team B | Handicap | Home (-6.5)')[0] ?? null;
        $matched = app(PredictionMatcher::class)->match($selection);

        $this->assertNotNull($matched);
        $this->assertSame($prediction->id, $matched->id);
        $this->assertSame(6.5, $matched->line);
        $this->assertGreaterThan(52.0, (float) $matched->probability);
    }

    public function test_rugby_markets_settle_from_match_score(): void
    {
        $league = League::factory()->create(['name' => 'United Rugby Championship', 'sport' => 'rugby']);
        $home = Team::factory()->create(['name' => 'Team A', 'sport' => 'rugby']);
        $away = Team::factory()->create(['name' => 'Team B', 'sport' => 'rugby']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'rugby',
            'status' => FixtureStatus::Finished,
            'home_score' => 28,
            'away_score' => 17,
            'kickoff_at' => now()->subHours(3),
        ]);
        $rows = [
            ['double_chance', 'home_or_draw', 'Home or Draw', null, 'won'],
            ['draw_no_bet', 'home_dnb', 'Home (Draw No Bet)', null, 'won'],
            ['handicap', 'home', 'Home -7.5', 7.5, 'won'],
            ['total_points', 'under', 'Under 45.5', 45.5, 'won'],
            ['team_points', 'over', 'Over 24.5', 24.5, 'won'],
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
