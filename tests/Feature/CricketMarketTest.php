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

class CricketMarketTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_cricket_market_names_map_to_canonical_codes_and_lines(): void
    {
        $resolver = app(BookingCodeResolver::class);
        $parser = app(SlipTextParser::class);

        $this->assertSame(['double_chance', 'home_or_away'], $resolver->canonicalCodes('Double Chance', 'Home or Away'));
        $this->assertSame(['draw_no_bet', 'home_dnb'], $resolver->canonicalCodes('Draw No Bet', 'Home'));
        $this->assertSame(['handicap', 'home'], $resolver->canonicalCodes('Handicap', 'Home (-10.5)'));
        $this->assertSame(10.5, $resolver->canonicalLine('Handicap', 'Home (-10.5)'));
        $this->assertSame(['total_runs', 'over'], $resolver->canonicalCodes('Total Runs', 'Over 300.5'));
        $this->assertSame(300.5, $resolver->canonicalLine('Total Runs', 'Over 300.5'));
        $this->assertSame(['team_runs', 'over'], $resolver->canonicalCodes('Team Runs', 'Over 160.5'));
        $this->assertSame(160.5, $resolver->canonicalLine('Team Runs', 'Over 160.5'));

        $selection = $parser->parse('Team A vs Team B | Total Runs | Over 300.5')[0] ?? null;
        $this->assertSame('total_runs', $selection['market_code'] ?? null);
        $this->assertSame('over', $selection['outcome_code'] ?? null);
        $this->assertSame(300.5, $selection['line'] ?? null);
    }

    public function test_cricket_total_runs_matches_the_slip_line(): void
    {
        $league = League::factory()->create(['name' => 'Australian Big Bash League', 'sport' => 'cricket']);
        $home = Team::factory()->create(['name' => 'Team A', 'sport' => 'cricket']);
        $away = Team::factory()->create(['name' => 'Team B', 'sport' => 'cricket']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'cricket',
            'status' => FixtureStatus::Scheduled,
            'kickoff_at' => now()->addHours(2),
        ]);
        $market = PredictionMarket::where('code', 'total_runs')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'over',
            'outcome_label' => 'Over 300.5',
            'probability' => 52.0,
            'line' => 300.5,
            'predicted_value' => 310.0,
            'residual_std' => 55.0,
            'confidence' => PredictionConfidence::Medium,
        ]);

        $selection = app(SlipTextParser::class)->parse('Team A vs Team B | Total Runs | Over 320.5')[0] ?? null;
        $matched = app(PredictionMatcher::class)->match($selection);

        $this->assertNotNull($matched);
        $this->assertSame($prediction->id, $matched->id);
        $this->assertSame(320.5, $matched->line);
        $this->assertLessThan(52.0, (float) $matched->probability);
    }

    public function test_cricket_markets_settle_from_run_totals(): void
    {
        $league = League::factory()->create(['name' => 'Australian Big Bash League', 'sport' => 'cricket']);
        $home = Team::factory()->create(['name' => 'Team A', 'sport' => 'cricket']);
        $away = Team::factory()->create(['name' => 'Team B', 'sport' => 'cricket']);
        $fixture = Fixture::factory()->create([
            'league_id' => $league->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'sport' => 'cricket',
            'status' => FixtureStatus::Finished,
            'home_score' => 180,
            'away_score' => 170,
            'kickoff_at' => now()->subHours(3),
        ]);
        $rows = [
            ['double_chance', 'home_or_draw', 'Home or Draw', null, 'won'],
            ['draw_no_bet', 'home_dnb', 'Home (Draw No Bet)', null, 'won'],
            ['handicap', 'home', 'Home -5.5', 5.5, 'won'],
            ['total_runs', 'under', 'Under 360.5', 360.5, 'won'],
            ['team_runs', 'over', 'Over 170.5', 170.5, 'won'],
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
