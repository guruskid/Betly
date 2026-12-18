<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Models\SystemSetting;
use App\Services\Prediction\PredictionService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PredictionGenerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_engine_response_is_persisted_with_recommended_outcomes(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);

        $this->fakeEngine($fixture);

        $result = app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertSame([], $result['errors']);
        $this->assertSame(5, $result['predictions']);
        $this->assertSame(5, Prediction::where('fixture_id', $fixture->id)->count());
        $this->assertSame(2, Prediction::where('fixture_id', $fixture->id)->where('is_recommended', true)->count());
        $this->assertDatabaseHas('predictions', [
            'fixture_id' => $fixture->id,
            'outcome_code' => 'home',
            'is_recommended' => true,
            'model_version' => 'betly-test-1.0',
        ]);
        $this->assertDatabaseHas('predictions', [
            'fixture_id' => $fixture->id,
            'outcome_code' => 'draw',
            'is_recommended' => false,
        ]);
    }

    public function test_markets_without_a_configured_market_row_are_skipped(): void
    {
        $this->seed();
        PredictionMarket::where('code', 'match_result')->update(['is_active' => false]);

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);

        Http::fake([
            '*/predict' => Http::response([
                'predictions' => [[
                    'fixture_id' => $fixture->id,
                    'model_version' => 'betly-test-1.0',
                    'experimental' => true,
                    'data_quality' => 0.8,
                    'expected_goals' => ['home' => 1.4, 'away' => 1.1, 'total' => 2.5],
                    'markets' => [[
                        'code' => 'match_result',
                        'name' => 'Match Result',
                        'category' => 'result',
                        'outcomes' => [
                            ['code' => 'home', 'label' => 'Home Win', 'probability' => 50.0, 'confidence' => 'medium', 'explanation' => 'x'],
                            ['code' => 'draw', 'label' => 'Draw', 'probability' => 30.0, 'confidence' => 'low', 'explanation' => 'x'],
                            ['code' => 'away', 'label' => 'Away Win', 'probability' => 20.0, 'confidence' => 'low', 'explanation' => 'x'],
                        ],
                    ]],
                ]],
                'model' => ['version' => 'betly-test-1.0', 'experimental' => true],
            ]),
        ]);

        app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertSame(0, Prediction::count());
    }

    public function test_a_concurrent_insert_of_the_same_outcome_is_merged_instead_of_failing(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $this->fakeEngine($fixture);

        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $inserted = false;

        // Simulate a second generator writing the row between the lookup and
        // the insert, which is what happens when a queue worker and a CLI
        // backfill select the same fixture at the same moment.
        DB::listen(function (QueryExecuted $query) use (&$inserted, $fixture, $market): void {
            if ($inserted || ! str_contains($query->sql, 'select * from `predictions`')) {
                return;
            }

            if (! str_contains($query->sql, '`outcome_code`')) {
                return;
            }

            $inserted = true;

            DB::table('predictions')->insert([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'outcome_code' => 'home',
                'model_version' => 'rival-1.0',
                'outcome_label' => 'Home Win',
                'probability' => 33.0,
                'confidence' => 'low',
                'explanation' => 'Rival generator.',
                'is_recommended' => false,
                'is_experimental' => true,
                'generated_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $result = app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertSame([], $result['errors']);
        $this->assertSame(5, Prediction::where('fixture_id', $fixture->id)->count());
        $this->assertDatabaseHas('predictions', [
            'fixture_id' => $fixture->id,
            'outcome_code' => 'home',
            'model_version' => 'betly-test-1.0',
            'probability' => 49.20,
        ]);
    }

    public function test_live_and_started_fixtures_do_not_block_the_generation_batch(): void
    {
        $this->seed();

        // Live matches and stale "scheduled" rows stay in the public upcoming
        // scope, and they are ordered by kickoff before a real upcoming match.
        $live = Fixture::factory()->create([
            'kickoff_at' => now()->subHours(2),
            'status' => FixtureStatus::Live,
        ]);
        $stale = Fixture::factory()->create([
            'kickoff_at' => now()->subMinutes(5),
            'status' => FixtureStatus::Scheduled,
        ]);
        $open = Fixture::factory()->create([
            'kickoff_at' => now()->addHours(3),
            'status' => FixtureStatus::Scheduled,
        ]);

        $this->fakeEngine($open);

        $result = app(PredictionService::class)->generateForUpcoming(10);

        $this->assertSame([], $result['errors']);
        $this->assertSame(1, $result['fixtures']);
        $this->assertSame(5, Prediction::where('fixture_id', $open->id)->count());
        $this->assertSame(0, Prediction::whereIn('fixture_id', [$live->id, $stale->id])->count());
    }

    public function test_missing_active_markets_are_reported_instead_of_silently_storing_nothing(): void
    {
        $this->seed();
        PredictionMarket::query()->update(['is_active' => false]);

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);

        $result = app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertSame(0, $result['predictions']);
        $this->assertNotEmpty($result['errors']);
        $this->assertSame(0, Prediction::count());
    }

    public function test_empty_engine_response_is_reported_as_an_error(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);

        Http::fake([
            '*/predict' => Http::response([
                'predictions' => [],
                'model' => ['version' => 'betly-test-1.0', 'experimental' => true],
            ]),
        ]);

        $result = app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertSame(0, $result['predictions']);
        $this->assertArrayHasKey($fixture->id, $result['errors']);
        $this->assertSame(0, Prediction::count());
    }

    public function test_a_concurrent_history_insert_is_merged_instead_of_failing_the_batch(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $this->fakeEngine($fixture);

        $inserted = false;

        // Inject a competing history row immediately before this process tries
        // to archive its recommended pick, which is what happens when the
        // scheduled job and a manual backfill score the same fixture.
        DB::beforeExecuting(function (string $query) use (&$inserted): void {
            if ($inserted || ! str_starts_with($query, 'insert into `prediction_history`')) {
                return;
            }

            $inserted = true;

            DB::table('prediction_history')->insert([
                'prediction_id' => Prediction::query()->latest('id')->value('id'),
                'fixture_label' => 'Rival fixture',
                'league_name' => 'Rival league',
                'market_name' => 'Rival market',
                'market_category' => 'result',
                'outcome_label' => 'Rival pick',
                'probability' => 10.0,
                'confidence' => 'low',
                'status' => 'pending',
                'kickoff_at' => now(),
                'snapshot' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $result = app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertSame([], $result['errors']);
        $this->assertSame(5, Prediction::where('fixture_id', $fixture->id)->count());

        // Both recommended markets archive a row; the collided one is merged.
        $this->assertSame(2, PredictionHistory::where('fixture_id', $fixture->id)->count());
        $this->assertDatabaseHas('prediction_history', [
            'fixture_id' => $fixture->id,
            'outcome_label' => 'Home Win',
        ]);
    }

    public function test_stale_predictions_are_regenerated_but_fresh_ones_are_left_alone(): void
    {
        $this->seed();

        $stale = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $fresh = Fixture::factory()->create(['kickoff_at' => now()->addDays(2)]);

        Prediction::factory()->create([
            'fixture_id' => $stale->id,
            'generated_at' => now()->subHours(4),
        ]);
        Prediction::factory()->create([
            'fixture_id' => $fresh->id,
            'generated_at' => now(),
        ]);

        $this->fakeEngine($stale);

        $result = app(PredictionService::class)->generateForUpcoming(10);

        $this->assertSame([], $result['errors']);
        $this->assertSame(1, $result['fixtures']);
        $this->assertSame('betly-test-1.0', Prediction::where('fixture_id', $stale->id)->value('model_version'));
    }

    public function test_a_stale_lock_on_a_rescheduled_fixture_is_released_and_refreshed(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 12.0,
            'is_recommended' => true,
            'generated_at' => now()->subDays(2),
            'locked_at' => now()->subDays(2),
        ]);

        $this->fakeEngine($fixture);

        $result = app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertSame([], $result['errors']);

        $home = Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->where('prediction_market_id', $market->id)
            ->where('outcome_code', 'home')
            ->firstOrFail();

        $this->assertSame('betly-test-1.0', $home->model_version);
        $this->assertEqualsWithDelta(49.2, (float) $home->probability, 0.01);
        $this->assertNull($home->locked_at);
    }

    public function test_synced_bookmaker_odds_populate_the_value_edge(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'external_payload' => [
                'odds' => ['home' => 2.0, 'draw' => 3.5, 'away' => 3.8, 'over_2_5' => 1.9],
                'odds_source' => 'bet9ja',
            ],
        ]);

        $this->fakeEngine($fixture);

        app(PredictionService::class)->generateForFixtures([$fixture]);

        $home = Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->whereHas('market', fn ($market) => $market->where('code', 'match_result'))
            ->where('outcome_code', 'home')
            ->firstOrFail();

        $this->assertEqualsWithDelta(2.0, (float) $home->odds, 0.001);
        $this->assertEqualsWithDelta(50.0, (float) $home->implied_probability, 0.001);
        $this->assertEqualsWithDelta(-0.8, (float) $home->value_edge, 0.001);
    }

    public function test_a_priced_market_with_no_value_edge_is_not_recommended(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'external_payload' => [
                'odds' => ['home' => 1.8, 'draw' => 3.2, 'away' => 4.5],
            ],
        ]);
        $this->fakeEngine($fixture);

        $result = app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertSame([], $result['errors']);

        $home = Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->whereHas('market', fn ($market) => $market->where('code', 'match_result'))
            ->where('outcome_code', 'home')
            ->firstOrFail();

        $this->assertFalse($home->is_recommended);
        $this->assertSame(1.8, (float) $home->odds);
        $this->assertEqualsWithDelta(55.56, (float) $home->implied_probability, 0.01);
        $this->assertEqualsWithDelta(-6.36, (float) $home->value_edge, 0.01);
        $this->assertSame(0, Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->whereHas('market', fn ($market) => $market->where('code', 'match_result'))
            ->where('is_recommended', true)
            ->count());
    }

    public function test_value_gate_recommends_the_positive_edge_outcome_not_the_favourite(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'external_payload' => [
                'odds' => ['home' => 1.8, 'draw' => 3.4, 'away' => 5.0],
            ],
        ]);
        $this->fakeEngine($fixture);

        app(PredictionService::class)->generateForFixtures([$fixture]);

        $rows = Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->whereHas('market', fn ($market) => $market->where('code', 'match_result'))
            ->get()
            ->keyBy('outcome_code');

        $this->assertFalse($rows['home']->is_recommended);
        $this->assertFalse($rows['draw']->is_recommended);
        $this->assertTrue($rows['away']->is_recommended);
        $this->assertSame(5.0, (float) $rows['away']->odds);
        $this->assertEqualsWithDelta(20.0, (float) $rows['away']->implied_probability, 0.01);
        $this->assertEqualsWithDelta(3.7, (float) $rows['away']->value_edge, 0.01);
    }

    public function test_value_gate_uses_structured_odds_for_goal_and_btts_markets(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'external_payload' => [
                'odds' => [
                    'markets' => [
                        'match_result' => ['home' => 2.4, 'draw' => 3.8, 'away' => 5.0],
                        'btts' => ['yes' => 2.1, 'no' => 1.9],
                    ],
                ],
            ],
        ]);
        $this->fakeEngine($fixture);

        app(PredictionService::class)->generateForFixtures([$fixture]);

        $yes = Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->whereHas('market', fn ($market) => $market->where('code', 'btts'))
            ->where('outcome_code', 'yes')
            ->firstOrFail();

        $this->assertTrue($yes->is_recommended);
        $this->assertSame(2.1, (float) $yes->odds);
        $this->assertEqualsWithDelta(47.62, (float) $yes->implied_probability, 0.01);
        $this->assertEqualsWithDelta(6.38, (float) $yes->value_edge, 0.01);

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('2.10')
            ->assertSee('+6.4% edge');

        $this->get(route('home', ['fixture' => $fixture->id]))
            ->assertOk()
            ->assertSee('Market probabilities')
            ->assertSee('2.10')
            ->assertSee('+6.4% edge');

        $this->get(route('predictions.index'))
            ->assertOk()
            ->assertSee('2.40')
            ->assertSee('+7.5% edge');
    }

    public function test_value_gate_can_require_odds_for_every_recommendation(): void
    {
        $this->seed();
        config(['betly.require_odds_for_picks' => true]);

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $this->fakeEngine($fixture);

        app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertSame(0, Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->where('is_recommended', true)
            ->count());
    }

    public function test_a_successful_generation_clears_a_stale_engine_error(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        SystemSetting::put('ai.last_error', 'The prediction engine is unavailable. Start the AI service and retry.', 'string', 'ai');

        $this->fakeEngine($fixture);

        $result = app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertSame([], $result['errors']);
        $this->assertSame(5, $result['predictions']);
        $this->assertSame('', SystemSetting::get('ai.last_error'));
    }

    public function test_a_failed_generation_records_the_engine_error(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);

        Http::fake([
            '*/predict' => Http::response(['detail' => 'Engine down'], 503),
        ]);

        $result = app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertArrayHasKey($fixture->id, $result['errors']);
        $this->assertStringContainsString('Engine down', (string) SystemSetting::get('ai.last_error'));
    }

    private function fakeEngine(Fixture $fixture): void
    {
        Http::fake([
            '*/predict' => Http::response([
                'predictions' => [[
                    'fixture_id' => $fixture->id,
                    'model_version' => 'betly-test-1.0',
                    'experimental' => true,
                    'data_quality' => 0.75,
                    'expected_goals' => ['home' => 1.62, 'away' => 1.08, 'total' => 2.7],
                    'markets' => [
                        [
                            'code' => 'match_result',
                            'name' => 'Match Result',
                            'category' => 'result',
                            'outcomes' => [
                                ['code' => 'home', 'label' => 'Home Win', 'probability' => 49.2, 'confidence' => 'medium', 'explanation' => 'Home edge.'],
                                ['code' => 'draw', 'label' => 'Draw', 'probability' => 27.1, 'confidence' => 'low', 'explanation' => 'Draw.'],
                                ['code' => 'away', 'label' => 'Away Win', 'probability' => 23.7, 'confidence' => 'low', 'explanation' => 'Away.'],
                            ],
                        ],
                        [
                            'code' => 'btts',
                            'name' => 'Both Teams To Score',
                            'category' => 'goals',
                            'outcomes' => [
                                ['code' => 'yes', 'label' => 'Both Teams To Score — Yes', 'probability' => 54.0, 'confidence' => 'medium', 'explanation' => 'Both score.'],
                                ['code' => 'no', 'label' => 'Both Teams To Score — No', 'probability' => 46.0, 'confidence' => 'low', 'explanation' => 'One blank.'],
                            ],
                        ],
                    ],
                ]],
                'model' => ['version' => 'betly-test-1.0', 'experimental' => true],
            ]),
        ]);
    }
}
