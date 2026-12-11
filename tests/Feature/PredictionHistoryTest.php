<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Services\Prediction\PredictionService;
use App\Services\Prediction\PredictionSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PredictionHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_pick_is_recorded_as_pending_then_settled_without_rewriting_the_snapshot(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        Http::fake([
            '*/predict' => Http::response([
                'predictions' => [[
                    'fixture_id' => $fixture->id,
                    'model_version' => 'betly-history-test',
                    'experimental' => true,
                    'data_quality' => 0.8,
                    'expected_goals' => ['home' => 1.5, 'away' => 1.1, 'total' => 2.6],
                    'markets' => [[
                        'code' => 'match_result',
                        'name' => 'Match Result',
                        'category' => 'result',
                        'outcomes' => [
                            ['code' => 'home', 'label' => 'Home Win', 'probability' => 52.5, 'confidence' => 'high', 'explanation' => 'Home edge.'],
                            ['code' => 'draw', 'label' => 'Draw', 'probability' => 26.0, 'confidence' => 'low', 'explanation' => 'Draw.'],
                            ['code' => 'away', 'label' => 'Away Win', 'probability' => 21.5, 'confidence' => 'low', 'explanation' => 'Away.'],
                        ],
                    ]],
                ]],
                'model' => ['version' => 'betly-history-test', 'experimental' => true],
            ]),
        ]);

        app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertDatabaseCount('prediction_history', 1);
        $history = PredictionHistory::firstOrFail();
        $this->assertSame('pending', $history->status->value);
        $this->assertSame(52.5, (float) $history->probability);
        $snapshot = $history->snapshot;

        $fixture->update([
            'status' => FixtureStatus::Finished,
            'kickoff_at' => now()->subHours(2),
            'home_score' => 1,
            'away_score' => 0,
            'ht_home_score' => 1,
            'ht_away_score' => 0,
        ]);

        app(PredictionSettlementService::class)->settleFixture($fixture->fresh());

        $history->refresh();
        $this->assertSame('won', $history->status->value);
        $this->assertSame(52.5, (float) $history->probability);
        $this->assertSame($snapshot['actual_outcome'] ?? null, null);
        $this->assertSame('Home Win', $history->snapshot['actual_outcome']);

        // Re-running settlement cannot rewrite the settled record.
        app(PredictionSettlementService::class)->settleFixture($fixture->fresh());
        $history->refresh();
        $this->assertSame('won', $history->status->value);
        $this->assertSame(52.5, (float) $history->probability);
    }

    public function test_results_page_can_filter_by_each_specific_market(): void
    {
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->subDay()]);

        PredictionHistory::query()->create([
            'fixture_id' => $fixture->id,
            'fixture_label' => 'Alpha vs Beta',
            'league_name' => 'Premier League',
            'market_name' => 'Both Teams To Score',
            'market_category' => 'goals',
            'outcome_label' => 'Both Teams To Score — Yes',
            'probability' => 55,
            'confidence' => 'medium',
            'status' => 'won',
            'is_primary' => true,
            'kickoff_at' => now()->subDay(),
            'settled_at' => now(),
            'snapshot' => ['actual_outcome' => 'Both teams scored'],
        ]);

        PredictionHistory::query()->create([
            'fixture_id' => $fixture->id,
            'fixture_label' => 'Gamma vs Delta',
            'league_name' => 'La Liga',
            'market_name' => 'Total Goals 2.5',
            'market_category' => 'goals',
            'outcome_label' => 'Over 2.5 Goals',
            'probability' => 61,
            'confidence' => 'medium',
            'status' => 'won',
            'is_primary' => true,
            'kickoff_at' => now()->subDay(),
            'settled_at' => now(),
            'snapshot' => ['actual_outcome' => 'Over 2.5 goals'],
        ]);

        $this->get('/results?market='.urlencode('Both Teams To Score'))
            ->assertOk()
            ->assertSee('Both Teams To Score')
            ->assertDontSee('Over 2.5 Goals');
    }

    public function test_results_page_filters_history_by_date_range(): void
    {
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->subDay()]);

        foreach ([['Alpha vs Beta', now()->subDays(10)], ['Gamma vs Delta', now()->subDays(2)]] as [$label, $kickoff]) {
            PredictionHistory::query()->create([
                'fixture_id' => $fixture->id,
                'fixture_label' => $label,
                'league_name' => 'Premier League',
                'market_name' => 'Match Result',
                'market_category' => 'result',
                'outcome_label' => 'Home Win',
                'probability' => 55,
                'confidence' => 'medium',
                'status' => 'won',
                'is_primary' => true,
                'kickoff_at' => $kickoff,
                'settled_at' => now(),
                'snapshot' => ['actual_outcome' => 'Home win'],
            ]);
        }

        $from = now()->subDays(5)->toDateString();
        $to = now()->toDateString();

        $this->get('/results?from='.$from.'&to='.$to)
            ->assertOk()
            ->assertSee('Gamma vs Delta')
            ->assertDontSee('Alpha vs Beta');
    }
}
