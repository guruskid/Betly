<?php

namespace Tests\Feature;

use App\Enums\FixtureStatus;
use App\Enums\PredictionConfidence;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Services\Billing\PlanAccessService;
use App\Services\Prediction\PredictionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PredictionDataQualityTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_board_still_renders_when_the_quality_migration_has_not_run(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addHours(4)]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 58,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        // A code deploy that lands before its migration: the column is absent.
        Schema::table('predictions', fn ($table) => $table->dropColumn('data_quality'));
        Cache::forget('predictions:has_data_quality');

        $this->assertFalse(Prediction::hasDataQualityColumn());

        $this->get('/')->assertOk();
        $this->get('/predictions')->assertOk();
    }

    public function test_a_fixture_without_match_history_does_not_publish_a_model_call(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);

        Http::preventStrayRequests();
        Http::fake([
            '*/predict' => Http::response([
                'predictions' => [[
                    'fixture_id' => $fixture->id,
                    'model_version' => 'betly-test-1.0',
                    'experimental' => true,
                    'data_quality' => 0.15,
                    'expected_goals' => ['home' => 1.74, 'away' => 1.16, 'total' => 2.9],
                    'markets' => [
                        [
                            'code' => 'match_result',
                            'name' => 'Match Result',
                            'category' => 'result',
                            'outcomes' => [
                                ['code' => 'home', 'label' => 'Home Win', 'probability' => 50.51, 'confidence' => 'medium', 'explanation' => 'League baseline.'],
                                ['code' => 'draw', 'label' => 'Draw', 'probability' => 25.25, 'confidence' => 'low', 'explanation' => 'League baseline.'],
                                ['code' => 'away', 'label' => 'Away Win', 'probability' => 24.24, 'confidence' => 'low', 'explanation' => 'League baseline.'],
                            ],
                        ],
                        [
                            'code' => 'btts',
                            'name' => 'Both Teams To Score',
                            'category' => 'goals',
                            'outcomes' => [
                                ['code' => 'yes', 'label' => 'Both Teams To Score — Yes', 'probability' => 54.0, 'confidence' => 'medium', 'explanation' => 'League baseline.'],
                                ['code' => 'no', 'label' => 'Both Teams To Score — No', 'probability' => 46.0, 'confidence' => 'low', 'explanation' => 'League baseline.'],
                            ],
                        ],
                    ],
                ]],
                'model' => ['version' => 'betly-test-1.0', 'experimental' => true],
            ]),
        ]);

        $result = app(PredictionService::class)->generateForFixtures([$fixture]);

        $this->assertSame([], $result['errors']);
        $this->assertSame(5, $result['predictions']);
        $this->assertSame(0, Prediction::query()->where('fixture_id', $fixture->id)->where('is_recommended', true)->count());
        $this->assertSame(0.15, (float) Prediction::query()->where('fixture_id', $fixture->id)->value('data_quality'));
        $this->assertNull($fixture->fresh()->bestPrediction());

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('Insufficient data')
            ->assertSee('Not enough match history')
            ->assertDontSee('Model call')
            ->assertDontSee('Home Win');
    }

    public function test_a_low_quality_prediction_is_never_shown_as_the_model_call(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 50.51,
            'confidence' => PredictionConfidence::Medium,
            'data_quality' => 0.15,
            'is_recommended' => true,
        ]);

        $this->assertNull($fixture->fresh()->bestPrediction());
        $this->assertNull(app(PlanAccessService::class)->bestAccessiblePrediction($fixture->fresh(), null));

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('Insufficient data')
            ->assertDontSee('Model call')
            ->assertDontSee('Home Win')
            ->assertDontSee('50.5%')
            ->assertDontSee('Market probabilities');

        $this->get(route('predictions.index'))
            ->assertOk()
            ->assertDontSee('Not enough match data')
            ->assertDontSee($fixture->homeTeam->name);
    }

    public function test_the_home_panel_does_not_mix_insufficient_data_with_market_probabilities(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 50.51,
            'confidence' => PredictionConfidence::Medium,
            'data_quality' => 0.15,
            'is_recommended' => true,
        ]);

        $this->get(route('home', ['fixture' => $fixture->id]))
            ->assertOk()
            ->assertSee('Insufficient data')
            ->assertDontSee('Markets will appear when the engine has enough data')
            ->assertDontSee('Market probabilities')
            ->assertDontSee('Home Win');
    }

    public function test_a_live_match_without_reliable_data_is_hidden_from_the_live_board(): void
    {
        $this->seed();

        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        $thin = Fixture::factory()->create([
            'kickoff_at' => now()->subMinutes(30),
            'status' => FixtureStatus::Live,
        ]);
        Prediction::factory()->create([
            'fixture_id' => $thin->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 50.51,
            'confidence' => PredictionConfidence::Medium,
            'data_quality' => 0.15,
            'is_recommended' => true,
        ]);

        $solid = Fixture::factory()->create([
            'kickoff_at' => now()->subMinutes(20),
            'status' => FixtureStatus::Halftime,
        ]);
        Prediction::factory()->create([
            'fixture_id' => $solid->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'away',
            'outcome_label' => 'Away Win',
            'probability' => 61.0,
            'confidence' => PredictionConfidence::High,
            'data_quality' => 0.9,
            'is_recommended' => true,
        ]);

        $this->get(route('live.index'))
            ->assertOk()
            ->assertSee($solid->homeTeam->name)
            ->assertDontSee($thin->homeTeam->name)
            ->assertSee('Away Win')
            ->assertDontSee('Home Win')
            ->assertDontSee('No pre-match pick published');
    }

    public function test_a_deep_link_to_an_insufficient_data_fixture_is_honoured(): void
    {
        $this->seed();

        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        $publishable = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        Prediction::factory()->create([
            'fixture_id' => $publishable->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'away',
            'outcome_label' => 'Away Win',
            'probability' => 61.0,
            'confidence' => PredictionConfidence::High,
            'data_quality' => 0.9,
            'is_recommended' => true,
        ]);

        $thin = Fixture::factory()->create([
            'kickoff_at' => now()->addDays(2),
            'home_score' => null,
            'away_score' => null,
        ]);
        Prediction::factory()->create([
            'fixture_id' => $thin->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 50.51,
            'confidence' => PredictionConfidence::Medium,
            'data_quality' => 0.15,
            'is_recommended' => true,
        ]);

        $this->get(route('home', ['fixture' => $thin->id]))
            ->assertOk()
            ->assertSee($thin->homeTeam->short_name ?: $thin->homeTeam->name)
            ->assertSee('Insufficient data')
            ->assertDontSee('Markets will appear when the engine has enough data')
            ->assertDontSee('Home Win');
    }
}
