<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Models\PredictionResult;
use App\Models\Team;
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

    public function test_results_page_links_matches_to_their_full_match_result(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'league_id' => League::factory()->create(['name' => 'Result League'])->id,
            'home_team_id' => Team::factory()->create(['name' => 'Alpha FC'])->id,
            'away_team_id' => Team::factory()->create(['name' => 'Beta FC'])->id,
            'status' => FixtureStatus::Finished,
            'kickoff_at' => now()->subDay(),
            'home_score' => 2,
            'away_score' => 1,
            'ht_home_score' => 1,
            'ht_away_score' => 0,
        ]);

        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 55,
            'is_recommended' => true,
        ]);

        PredictionResult::query()->create([
            'prediction_id' => $prediction->id,
            'status' => 'won',
            'actual_outcome' => 'Home Win',
            'home_score' => 2,
            'away_score' => 1,
            'ht_home_score' => 1,
            'ht_away_score' => 0,
            'resolved_at' => now(),
        ]);

        PredictionHistory::query()->create([
            'prediction_id' => $prediction->id,
            'fixture_id' => $fixture->id,
            'league_id' => $fixture->league_id,
            'fixture_label' => 'Alpha FC vs Beta FC',
            'league_name' => 'Result League',
            'market_name' => 'Match Result',
            'market_category' => 'result',
            'outcome_label' => 'Home Win',
            'probability' => 55,
            'confidence' => 'medium',
            'status' => 'won',
            'is_backtest' => false,
            'is_primary' => true,
            'kickoff_at' => now()->subDay(),
            'settled_at' => now(),
            'snapshot' => [
                'market_code' => 'match_result',
                'actual_outcome' => 'Home Win',
                'score' => ['home' => 2, 'away' => 1],
            ],
        ]);

        $this->get(route('results.index'))
            ->assertOk()
            ->assertSee(route('results.show', $fixture), false)
            ->assertSee('View match')
            ->assertSee('2–1');

        $this->get(route('results.show', $fixture))
            ->assertOk()
            ->assertSee('Alpha FC')
            ->assertSee('Beta FC')
            ->assertSee('2 - 1')
            ->assertSee('HT 1–0')
            ->assertSee('Home win')
            ->assertSee('Full match result')
            ->assertSee('Home Win')
            ->assertSee('Won');
    }

    public function test_results_search_matches_separator_and_hyphen_variants(): void
    {
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->subHour()]);

        PredictionHistory::query()->create([
            'fixture_id' => $fixture->id,
            'fixture_label' => 'Emirates Club vs Dibba Al Hisn',
            'league_name' => 'UAE Division 1',
            'market_name' => 'Double Chance',
            'market_category' => 'result',
            'outcome_label' => 'Home or Away',
            'probability' => 74.61,
            'confidence' => 'high',
            'status' => 'lost',
            'is_primary' => true,
            'kickoff_at' => now()->subHour(),
            'settled_at' => now(),
            'snapshot' => ['actual_outcome' => 'Draw'],
        ]);

        $this->get(route('results.index', ['q' => 'Emirates Club - Dibba Al-Hisn']))
            ->assertOk()
            ->assertSee('Emirates Club vs Dibba Al Hisn');

        $this->get(route('results.index', ['q' => 'Dibba Al-Hisn']))
            ->assertOk()
            ->assertSee('Emirates Club vs Dibba Al Hisn');

        $this->get(route('results.index', ['q' => 'Emirates Club FC vs Dibba Al Hisn FC']))
            ->assertOk()
            ->assertSee('Emirates Club vs Dibba Al Hisn');
    }

    public function test_match_result_page_is_only_available_for_finished_matches(): void
    {
        $fixture = Fixture::factory()->create(['status' => FixtureStatus::Scheduled]);

        $this->get(route('results.show', $fixture))->assertNotFound();
    }

    public function test_match_result_page_hides_premium_markets_from_free_users(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->finished()->create();
        $freeMarket = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $premiumMarket = PredictionMarket::where('code', 'over_under_2_5')->firstOrFail();

        foreach ([
            [$freeMarket, 'home', 'Free Home Pick'],
            [$premiumMarket, 'over_2_5', 'Premium Over 2.5 Goals'],
        ] as [$market, $outcomeCode, $outcomeLabel]) {
            $prediction = Prediction::factory()->create([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'outcome_code' => $outcomeCode,
                'outcome_label' => $outcomeLabel,
                'is_recommended' => true,
            ]);

            PredictionResult::query()->create([
                'prediction_id' => $prediction->id,
                'status' => 'won',
                'actual_outcome' => 'Home Win',
                'home_score' => 2,
                'away_score' => 1,
                'resolved_at' => now(),
            ]);
        }

        $this->get(route('results.show', $fixture))
            ->assertOk()
            ->assertSee('Free Home Pick')
            ->assertDontSee('Premium Over 2.5 Goals');
    }
}
