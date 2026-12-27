<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Enums\PredictionConfidence;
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

    public function test_unbookable_markets_are_neither_stored_nor_published_as_recommended(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);

        Http::fake([
            '*/predict' => Http::response([
                'predictions' => [[
                    'fixture_id' => $fixture->id,
                    'model_version' => 'betly-test-1.0',
                    'experimental' => true,
                    'data_quality' => 0.75,
                    'expected_goals' => ['home' => 1.5, 'away' => 1.0, 'total' => 2.5],
                    'markets' => [
                        [
                            'code' => 'match_result',
                            'name' => 'Match Result',
                            'category' => 'result',
                            'outcomes' => [
                                ['code' => 'home', 'label' => 'Home Win', 'probability' => 56.0, 'confidence' => 'medium', 'explanation' => 'Home edge.'],
                                ['code' => 'draw', 'label' => 'Draw', 'probability' => 24.0, 'confidence' => 'low', 'explanation' => 'Draw.'],
                                ['code' => 'away', 'label' => 'Away Win', 'probability' => 20.0, 'confidence' => 'low', 'explanation' => 'Away.'],
                            ],
                        ],
                        [
                            'code' => 'set_winner',
                            'name' => 'Set Winner',
                            'category' => 'set',
                            'outcomes' => [
                                ['code' => 'home', 'label' => 'Home', 'probability' => 88.0, 'confidence' => 'high', 'explanation' => 'x'],
                                ['code' => 'away', 'label' => 'Away', 'probability' => 12.0, 'confidence' => 'low', 'explanation' => 'x'],
                            ],
                        ],
                    ],
                ]],
                'model' => ['version' => 'betly-test-1.0', 'experimental' => true],
            ]),
        ]);

        $result = app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertSame([], $result['errors']);

        $this->assertSame(0, Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->whereHas('market', fn ($market) => $market->where('code', 'set_winner'))
            ->count());

        $recommended = Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->where('is_recommended', true)
            ->with('market')
            ->get();

        $this->assertCount(1, $recommended);
        $this->assertSame('match_result', $recommended->first()->market->code);
    }

    public function test_recommendations_require_a_bookmaker_listing_the_fixture_and_supporting_the_market(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'external_payload' => [
                'odds_bookmakers' => [
                    'betking' => ['match_result' => ['home' => 1.8, 'draw' => 3.4, 'away' => 4.4]],
                ],
            ],
        ]);

        Http::fake([
            '*/predict' => Http::response([
                'predictions' => [[
                    'fixture_id' => $fixture->id,
                    'model_version' => 'betly-test-1.0',
                    'experimental' => true,
                    'data_quality' => 0.75,
                    'expected_goals' => ['home' => 1.5, 'away' => 1.0, 'total' => 2.5],
                    'markets' => [
                        [
                            'code' => 'match_result',
                            'name' => 'Match Result',
                            'category' => 'result',
                            'outcomes' => [
                                ['code' => 'home', 'label' => 'Home Win', 'probability' => 56.0, 'confidence' => 'medium', 'explanation' => 'x'],
                                ['code' => 'draw', 'label' => 'Draw', 'probability' => 24.0, 'confidence' => 'low', 'explanation' => 'x'],
                                ['code' => 'away', 'label' => 'Away Win', 'probability' => 20.0, 'confidence' => 'low', 'explanation' => 'x'],
                            ],
                        ],
                        [
                            'code' => 'away_team_streak_3',
                            'name' => 'Away Team To Score 3 or More Goals in a Row',
                            'category' => 'goals',
                            'outcomes' => [
                                ['code' => 'yes', 'label' => 'Yes', 'probability' => 20.0, 'confidence' => 'low', 'explanation' => 'x'],
                                ['code' => 'no', 'label' => 'No', 'probability' => 80.0, 'confidence' => 'high', 'explanation' => 'x'],
                            ],
                        ],
                    ],
                ]],
                'model' => ['version' => 'betly-test-1.0', 'experimental' => true],
            ]),
        ]);

        app(PredictionService::class)->generateForFixtures([$fixture]);

        $recommended = Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->where('is_recommended', true)
            ->with('market')
            ->get();

        $this->assertCount(1, $recommended);
        $this->assertSame('match_result', $recommended->first()->market->code);

        $this->assertSame(0, Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->whereHas('market', fn ($market) => $market->where('code', 'away_team_streak_3'))
            ->where('is_recommended', true)
            ->count());
    }

    public function test_recommendations_require_the_exact_goal_line_to_be_priced_by_a_bookmaker(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'external_payload' => [
                'odds_bookmakers' => [
                    'betking' => [
                        'source' => 'betking',
                        'over_0_5' => null,
                        'under_0_5' => null,
                        'over_1_5' => 1.24,
                        'under_1_5' => 3.65,
                        'markets' => [
                            'match_result' => ['home' => 1.9, 'draw' => 3.4, 'away' => 4.2],
                            'over_under_1_5' => ['over_1_5' => 1.24, 'under_1_5' => 3.65],
                        ],
                    ],
                    'sportybet' => [
                        'source' => 'sportybet',
                        'over_0_5' => null,
                        'under_0_5' => null,
                        'over_1_5' => 1.25,
                        'under_1_5' => 3.7,
                    ],
                ],
            ],
        ]);

        Http::fake([
            '*/predict' => Http::response([
                'predictions' => [[
                    'fixture_id' => $fixture->id,
                    'model_version' => 'betly-test-1.0',
                    'experimental' => false,
                    'data_quality' => 0.8,
                    'markets' => [
                        [
                            'code' => 'match_result',
                            'name' => 'Match Result',
                            'category' => 'result',
                            'outcomes' => [
                                ['code' => 'home', 'label' => 'Home Win', 'probability' => 55.0, 'confidence' => 'medium', 'explanation' => 'x'],
                                ['code' => 'draw', 'label' => 'Draw', 'probability' => 25.0, 'confidence' => 'low', 'explanation' => 'x'],
                                ['code' => 'away', 'label' => 'Away Win', 'probability' => 20.0, 'confidence' => 'low', 'explanation' => 'x'],
                            ],
                        ],
                        [
                            'code' => 'over_under_0_5',
                            'name' => 'Total Goals 0.5',
                            'category' => 'goals',
                            'outcomes' => [
                                ['code' => 'over_0_5', 'label' => 'Over 0.5 Goals', 'probability' => 94.0, 'confidence' => 'high', 'explanation' => 'x'],
                                ['code' => 'under_0_5', 'label' => 'Under 0.5 Goals', 'probability' => 6.0, 'confidence' => 'low', 'explanation' => 'x'],
                            ],
                        ],
                        [
                            'code' => 'over_under_1_5',
                            'name' => 'Total Goals 1.5',
                            'category' => 'goals',
                            'outcomes' => [
                                ['code' => 'over_1_5', 'label' => 'Over 1.5 Goals', 'probability' => 82.0, 'confidence' => 'high', 'explanation' => 'x'],
                                ['code' => 'under_1_5', 'label' => 'Under 1.5 Goals', 'probability' => 18.0, 'confidence' => 'low', 'explanation' => 'x'],
                            ],
                        ],
                    ],
                ]],
                'model' => ['version' => 'betly-test-1.0', 'experimental' => false],
            ]),
        ]);

        app(PredictionService::class)->generateForFixtures([$fixture]);

        $recommended = Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->where('is_recommended', true)
            ->with('market')
            ->get();

        $this->assertCount(2, $recommended);
        $this->assertContains('match_result', $recommended->pluck('market.code')->all());
        $this->assertContains('over_under_1_5', $recommended->pluck('market.code')->all());
        $this->assertNotContains('over_under_0_5', $recommended->pluck('market.code')->all());

        $this->assertSame(0, Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->whereHas('market', fn ($market) => $market->where('code', 'over_under_0_5'))
            ->count());
    }

    public function test_half_time_goal_markets_are_published_when_a_listed_bookmaker_supports_them(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'external_payload' => [
                'odds_bookmakers' => [
                    'betking' => [
                        'source' => 'betking',
                        'markets' => [
                            'match_result' => ['home' => 2.2, 'draw' => 3.5, 'away' => 3.3],
                            'ht_over_under_2_5' => ['over_2_5' => 6.4, 'under_2_5' => 1.13],
                        ],
                    ],
                    'sportybet' => [
                        'source' => 'sportybet',
                        'markets' => [
                            'ht_over_under_2_5' => ['over_2_5' => 6.5, 'under_2_5' => 1.14],
                        ],
                    ],
                ],
            ],
        ]);

        Http::fake([
            '*/predict' => Http::response([
                'predictions' => [[
                    'fixture_id' => $fixture->id,
                    'model_version' => 'betly-test-1.0',
                    'experimental' => false,
                    'data_quality' => 0.8,
                    'markets' => [
                        [
                            'code' => 'match_result',
                            'name' => 'Match Result',
                            'category' => 'result',
                            'outcomes' => [
                                ['code' => 'home', 'label' => 'Home Win', 'probability' => 42.0, 'confidence' => 'medium', 'explanation' => 'x'],
                                ['code' => 'draw', 'label' => 'Draw', 'probability' => 27.0, 'confidence' => 'low', 'explanation' => 'x'],
                                ['code' => 'away', 'label' => 'Away Win', 'probability' => 31.0, 'confidence' => 'low', 'explanation' => 'x'],
                            ],
                        ],
                        [
                            'code' => 'ht_over_under_2_5',
                            'name' => 'Half-time Goals 2.5',
                            'category' => 'halftime',
                            'outcomes' => [
                                ['code' => 'over_2_5', 'label' => 'Over 2.5 First-Half Goals', 'probability' => 14.0, 'confidence' => 'low', 'explanation' => 'x'],
                                ['code' => 'under_2_5', 'label' => 'Under 2.5 First-Half Goals', 'probability' => 86.0, 'confidence' => 'high', 'explanation' => 'x'],
                            ],
                        ],
                    ],
                ]],
                'model' => ['version' => 'betly-test-1.0', 'experimental' => false],
            ]),
        ]);

        app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertSame(2, Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->whereHas('market', fn ($market) => $market->where('code', 'ht_over_under_2_5'))
            ->count());

        $this->assertDatabaseHas('predictions', [
            'fixture_id' => $fixture->id,
            'outcome_code' => 'under_2_5',
            'is_recommended' => true,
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
            'generated_at' => now()->subMinutes(30),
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

    public function test_a_priced_market_still_recommends_the_favourite_without_a_value_edge(): void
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

        $this->assertTrue($home->is_recommended);
        $this->assertSame(1.8, (float) $home->odds);
        $this->assertEqualsWithDelta(55.56, (float) $home->implied_probability, 0.01);
        $this->assertEqualsWithDelta(-6.36, (float) $home->value_edge, 0.01);
        $this->assertSame(1, Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->whereHas('market', fn ($market) => $market->where('code', 'match_result'))
            ->where('is_recommended', true)
            ->count());
    }

    public function test_value_edge_is_informational_and_never_replaces_the_favourite(): void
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

        $this->assertTrue($rows['home']->is_recommended);
        $this->assertFalse($rows['draw']->is_recommended);
        $this->assertFalse($rows['away']->is_recommended);
        $this->assertSame(5.0, (float) $rows['away']->odds);
        $this->assertEqualsWithDelta(20.0, (float) $rows['away']->implied_probability, 0.01);
        $this->assertEqualsWithDelta(3.7, (float) $rows['away']->value_edge, 0.01);
    }

    public function test_structured_odds_populate_value_edges_for_goal_and_btts_markets(): void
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

        $home = Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->whereHas('market', fn ($market) => $market->where('code', 'match_result'))
            ->where('outcome_code', 'home')
            ->firstOrFail();

        $this->assertTrue($home->is_recommended);
        $this->assertSame(2.4, (float) $home->odds);
        $this->assertEqualsWithDelta(41.67, (float) $home->implied_probability, 0.01);
        $this->assertEqualsWithDelta(7.53, (float) $home->value_edge, 0.01);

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
            ->assertSee('2.10')
            ->assertSee('+6.4% edge');
    }

    public function test_picks_can_still_require_odds_before_being_published(): void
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

    public function test_refreshing_a_pick_removes_the_stale_pending_history_row(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        $oldPick = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'away',
            'outcome_label' => 'Away Win',
            'probability' => 20.0,
            'is_recommended' => false,
        ]);

        PredictionHistory::query()->create([
            'prediction_id' => $oldPick->id,
            'fixture_id' => $fixture->id,
            'fixture_label' => $fixture->fixtureLabel(),
            'market_name' => $market->name,
            'market_category' => $market->category,
            'outcome_label' => 'Away Win',
            'probability' => 20.0,
            'confidence' => 'low',
            'status' => 'pending',
            'is_backtest' => false,
            'is_primary' => false,
            'kickoff_at' => $fixture->kickoff_at,
            'snapshot' => ['market_code' => $market->code],
        ]);

        $this->fakeEngine($fixture);

        app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertDatabaseMissing('prediction_history', [
            'prediction_id' => $oldPick->id,
        ]);
        $this->assertDatabaseHas('prediction_history', [
            'fixture_id' => $fixture->id,
            'outcome_label' => 'Home Win',
            'status' => 'pending',
        ]);
    }

    public function test_repair_command_restores_the_favourite_and_prunes_stale_history(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        $favourite = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 65.0,
            'is_recommended' => false,
        ]);
        $longshot = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'away',
            'outcome_label' => 'Away Win',
            'probability' => 15.0,
            'odds' => 12.0,
            'value_edge' => 6.0,
            'is_recommended' => true,
        ]);

        PredictionHistory::query()->create([
            'prediction_id' => $longshot->id,
            'fixture_id' => $fixture->id,
            'fixture_label' => $fixture->fixtureLabel(),
            'market_name' => $market->name,
            'market_category' => $market->category,
            'outcome_label' => 'Away Win',
            'probability' => 15.0,
            'confidence' => 'low',
            'status' => 'pending',
            'is_backtest' => false,
            'is_primary' => true,
            'kickoff_at' => $fixture->kickoff_at,
            'snapshot' => ['market_code' => $market->code],
        ]);

        $this->artisan('betly:repair-recommendations')
            ->expectsOutputToContain('Recommendations repaired')
            ->assertExitCode(0);

        $this->assertTrue($favourite->fresh()->is_recommended);
        $this->assertFalse($longshot->fresh()->is_recommended);
        $this->assertDatabaseMissing('prediction_history', ['prediction_id' => $longshot->id]);
        $this->assertDatabaseHas('prediction_history', [
            'prediction_id' => $favourite->id,
            'outcome_label' => 'Home Win',
            'status' => 'pending',
        ]);
    }

    public function test_repair_command_dry_run_changes_nothing(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'probability' => 65.0,
            'is_recommended' => false,
        ]);
        $longshot = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'away',
            'probability' => 15.0,
            'is_recommended' => true,
        ]);

        $this->artisan('betly:repair-recommendations', ['--dry-run' => true])
            ->expectsOutputToContain('Dry run')
            ->assertExitCode(0);

        $this->assertTrue($longshot->fresh()->is_recommended);
    }

    public function test_repair_clears_legacy_recommendations_for_unbookable_markets(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'set_winner')->firstOrFail();
        $stale = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home',
            'probability' => 82.0,
            'confidence' => PredictionConfidence::High,
            'data_quality' => 0.8,
            'is_recommended' => true,
        ]);

        $result = app(PredictionService::class)->repairUnlockedRecommendations();

        $this->assertGreaterThanOrEqual(1, $result['cleared']);
        $this->assertGreaterThanOrEqual(1, $result['removed_predictions']);
        $this->assertDatabaseMissing('predictions', ['id' => $stale->id]);
    }

    public function test_low_confidence_and_novelty_markets_are_not_recommended(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);

        Http::fake([
            '*/predict' => Http::response([
                'predictions' => [[
                    'fixture_id' => $fixture->id,
                    'model_version' => 'betly-test-1.0',
                    'experimental' => false,
                    'data_quality' => 0.75,
                    'expected_goals' => ['home' => 1.6, 'away' => 1.0, 'total' => 2.6],
                    'markets' => [
                        [
                            'code' => 'match_result',
                            'name' => 'Match Result',
                            'category' => 'result',
                            'outcomes' => [
                                ['code' => 'home', 'label' => 'Home Win', 'probability' => 55.0, 'confidence' => 'medium', 'explanation' => 'x'],
                                ['code' => 'draw', 'label' => 'Draw', 'probability' => 25.0, 'confidence' => 'low', 'explanation' => 'x'],
                                ['code' => 'away', 'label' => 'Away Win', 'probability' => 20.0, 'confidence' => 'low', 'explanation' => 'x'],
                            ],
                        ],
                        [
                            'code' => 'btts',
                            'name' => 'Both Teams To Score',
                            'category' => 'goals',
                            'outcomes' => [
                                ['code' => 'yes', 'label' => 'Both Teams To Score — Yes', 'probability' => 51.36, 'confidence' => 'low', 'explanation' => 'x'],
                                ['code' => 'no', 'label' => 'Both Teams To Score — No', 'probability' => 48.64, 'confidence' => 'low', 'explanation' => 'x'],
                            ],
                        ],
                        [
                            'code' => 'correct_score',
                            'name' => 'Correct Score',
                            'category' => 'score',
                            'outcomes' => [
                                ['code' => '1_1', 'label' => '1-1', 'probability' => 11.26, 'confidence' => 'low', 'explanation' => 'x'],
                                ['code' => '2_0', 'label' => '2-0', 'probability' => 9.65, 'confidence' => 'low', 'explanation' => 'x'],
                            ],
                        ],
                    ],
                ]],
                'model' => ['version' => 'betly-test-1.0', 'experimental' => false],
            ]),
        ]);

        $result = app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertSame([], $result['errors']);

        $recommended = Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->where('is_recommended', true)
            ->with('market')
            ->get();

        $this->assertCount(1, $recommended);
        $this->assertSame('match_result', $recommended->first()->market->code);
        $this->assertSame('home', $recommended->first()->outcome_code);

        $this->assertSame(0, Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->whereHas('market', fn ($market) => $market->whereIn('code', ['btts', 'correct_score']))
            ->where('is_recommended', true)
            ->count());

        $this->assertSame(1, PredictionHistory::where('fixture_id', $fixture->id)->count());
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

    public function test_draw_exposed_double_chance_and_streak_markets_are_never_recommended(): void
    {
        $this->seed();

        $coverage = [
            'match_result' => ['home' => 1.8, 'draw' => 3.5, 'away' => 4.0],
            'double_chance' => ['home_or_away' => 1.25],
            'home_team_streak_3' => ['no' => 1.1],
            'away_team_streak_3' => ['no' => 1.1],
            'any_team_streak_3' => ['no' => 1.2],
        ];
        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'external_payload' => [
                'odds_bookmakers' => ['betking' => $coverage],
            ],
        ]);

        Http::fake([
            '*/predict' => Http::response([
                'predictions' => [[
                    'fixture_id' => $fixture->id,
                    'model_version' => 'betly-test-1.0',
                    'experimental' => true,
                    'data_quality' => 0.75,
                    'expected_goals' => ['home' => 1.5, 'away' => 1.0, 'total' => 2.5],
                    'markets' => [
                        [
                            'code' => 'match_result',
                            'name' => 'Match Result',
                            'category' => 'result',
                            'outcomes' => [
                                ['code' => 'home', 'label' => 'Home Win', 'probability' => 55.0, 'confidence' => 'medium', 'explanation' => 'x'],
                                ['code' => 'draw', 'label' => 'Draw', 'probability' => 20.0, 'confidence' => 'low', 'explanation' => 'x'],
                                ['code' => 'away', 'label' => 'Away Win', 'probability' => 25.0, 'confidence' => 'low', 'explanation' => 'x'],
                            ],
                        ],
                        [
                            'code' => 'double_chance',
                            'name' => 'Double Chance',
                            'category' => 'result',
                            'outcomes' => [
                                ['code' => 'home_or_away', 'label' => 'Home or Away', 'probability' => 80.0, 'confidence' => 'high', 'explanation' => 'x'],
                                ['code' => 'home_or_draw', 'label' => 'Home or Draw', 'probability' => 75.0, 'confidence' => 'high', 'explanation' => 'x'],
                                ['code' => 'draw_or_away', 'label' => 'Draw or Away', 'probability' => 45.0, 'confidence' => 'low', 'explanation' => 'x'],
                            ],
                        ],
                        [
                            'code' => 'home_team_streak_3',
                            'name' => 'Home Team To Score 3 or More Goals in a Row',
                            'category' => 'goals',
                            'outcomes' => [
                                ['code' => 'yes', 'label' => 'Yes', 'probability' => 11.7, 'confidence' => 'low', 'explanation' => 'x'],
                                ['code' => 'no', 'label' => 'No', 'probability' => 88.3, 'confidence' => 'high', 'explanation' => 'x'],
                            ],
                        ],
                        [
                            'code' => 'away_team_streak_3',
                            'name' => 'Away Team To Score 3 or More Goals in a Row',
                            'category' => 'goals',
                            'outcomes' => [
                                ['code' => 'yes', 'label' => 'Yes', 'probability' => 13.5, 'confidence' => 'low', 'explanation' => 'x'],
                                ['code' => 'no', 'label' => 'No', 'probability' => 86.5, 'confidence' => 'high', 'explanation' => 'x'],
                            ],
                        ],
                        [
                            'code' => 'any_team_streak_3',
                            'name' => 'Any Team To Score 3 or More Goals in a Row',
                            'category' => 'goals',
                            'outcomes' => [
                                ['code' => 'yes', 'label' => 'Yes', 'probability' => 24.7, 'confidence' => 'low', 'explanation' => 'x'],
                                ['code' => 'no', 'label' => 'No', 'probability' => 75.3, 'confidence' => 'high', 'explanation' => 'x'],
                            ],
                        ],
                    ],
                ]],
                'model' => ['version' => 'betly-test-1.0', 'experimental' => true],
            ]),
        ]);

        app(PredictionService::class)->generateForFixtures([$fixture]);

        $recommended = Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->where('is_recommended', true)
            ->with('market')
            ->get();

        $this->assertCount(1, $recommended);
        $this->assertSame('match_result', $recommended->first()->market->code);
        $this->assertSame('home', $recommended->first()->outcome_code);
    }

    public function test_repair_clears_excluded_double_chance_and_streak_recommendations(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'external_payload' => [
                'odds_bookmakers' => ['betking' => ['match_result' => ['home' => 1.8]]],
            ],
        ]);

        $matchResult = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $doubleChance = PredictionMarket::where('code', 'double_chance')->firstOrFail();
        $streak = PredictionMarket::where('code', 'home_team_streak_3')->firstOrFail();

        $home = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $matchResult->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 60.0,
            'confidence' => PredictionConfidence::High,
            'data_quality' => 0.8,
            'is_recommended' => true,
        ]);
        $noDraw = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $doubleChance->id,
            'outcome_code' => 'home_or_away',
            'outcome_label' => 'Home or Away',
            'probability' => 74.6,
            'confidence' => PredictionConfidence::High,
            'data_quality' => 0.8,
            'is_recommended' => true,
        ]);
        $streakNo = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $streak->id,
            'outcome_code' => 'no',
            'outcome_label' => 'No',
            'probability' => 88.3,
            'confidence' => PredictionConfidence::High,
            'data_quality' => 0.8,
            'is_recommended' => true,
        ]);

        $this->artisan('betly:repair-recommendations')->assertExitCode(0);

        $this->assertTrue($home->fresh()->is_recommended);
        $this->assertFalse($noDraw->fresh()->is_recommended);
        $this->assertDatabaseMissing('predictions', ['id' => $streakNo->id]);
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
