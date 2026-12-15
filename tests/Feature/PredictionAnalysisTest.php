<?php

namespace Tests\Feature;

use App\Jobs\GeneratePredictionAnalysisJob;
use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionAnalysis;
use App\Models\PredictionMarket;
use App\Services\Prediction\PredictionAnalysisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PredictionAnalysisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'betly.analysis.enabled' => true,
            'betly.analysis.auto' => true,
            'betly.analysis.minimum_data_quality' => 0.0,
            'betly.analysis.ttl_minutes' => 720,
        ]);

        Cache::flush();
    }

    public function test_valid_engine_response_is_stored_with_trusted_probabilities(): void
    {
        $fixture = $this->fixtureWithPredictions();

        Http::fake([
            '*/analysis' => Http::response($this->validResponse()),
        ]);

        $analysis = app(PredictionAnalysisService::class)->analyse($fixture);

        $this->assertNotNull($analysis);
        $this->assertSame(PredictionAnalysis::STATUS_COMPLETED, $analysis->status);
        $this->assertSame('qwen', $analysis->source);
        $this->assertSame('qwen3:4b', $analysis->model_name);
        $this->assertSame('limited', $analysis->data_quality);

        $stored = $analysis->payload['analysis'];

        // The fixture id and market name come from Betly, not from the LLM.
        $this->assertSame($fixture->id, $stored['fixture_id']);
        $this->assertSame('Both Teams To Score', $stored['market_analysis'][0]['market_name']);
        $this->assertCount(1, $stored['market_analysis']);

        // Unknown markets and injected probability fields are dropped.
        $this->assertArrayNotHasKey('probabilities', $stored);
        $this->assertArrayNotHasKey('fixture_id', $stored['market_analysis'][0]);
    }

    public function test_identical_input_reuses_the_stored_analysis(): void
    {
        $fixture = $this->fixtureWithPredictions();

        Http::fake([
            '*/analysis' => Http::response($this->validResponse()),
        ]);

        $service = app(PredictionAnalysisService::class);

        $first = $service->analyse($fixture);
        $second = $service->analyse($fixture->fresh());

        $this->assertSame($first->id, $second->id);
        Http::assertSentCount(1);
    }

    public function test_identical_regenerated_predictions_refresh_the_review_timestamp(): void
    {
        $fixture = $this->fixtureWithPredictions();

        Http::fake([
            '*/analysis' => Http::response($this->validResponse()),
        ]);

        $service = app(PredictionAnalysisService::class);
        $first = $service->analyse($fixture);

        $this->travel(5)->seconds();

        Prediction::where('fixture_id', $fixture->id)->update(['generated_at' => now()]);

        // Rewritten prediction rows with identical output keep the review
        // visible and refresh its timestamp instead of hiding it.
        $this->assertNotNull($service->forFixture($fixture));

        $second = $service->analyse($fixture->fresh());

        $this->assertSame($first->id, $second->id);
        $this->assertNotNull($service->forFixture($fixture));
        Http::assertSentCount(1);
    }

    public function test_pending_review_does_not_block_the_next_fixture(): void
    {
        Queue::fake();

        $market = PredictionMarket::factory()->create([
            'code' => 'btts',
            'name' => 'Both Teams To Score',
            'is_active' => true,
        ]);

        $first = $this->fixtureWithPredictions($market);
        $second = $this->fixtureWithPredictions($market);

        $first->update(['kickoff_at' => now()->addHours(2)]);
        $second->update(['kickoff_at' => now()->addHours(3)]);

        PredictionAnalysis::create([
            'fixture_id' => $first->id,
            'status' => PredictionAnalysis::STATUS_PENDING,
            'requested_at' => now(),
        ]);

        $queued = app(PredictionAnalysisService::class)->requestMany(1);

        $this->assertSame(1, $queued);
        $this->assertDatabaseHas('prediction_analyses', [
            'fixture_id' => $second->id,
            'status' => PredictionAnalysis::STATUS_PENDING,
        ]);
        Queue::assertPushed(GeneratePredictionAnalysisJob::class, fn ($job) => $job->fixtureId === $second->id);
    }

    public function test_fixture_without_active_predictions_is_skipped(): void
    {
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);

        Http::fake();

        $analysis = app(PredictionAnalysisService::class)->analyse($fixture);

        $this->assertSame(PredictionAnalysis::STATUS_SKIPPED, $analysis?->status);
        $this->assertStringContainsString('no active market', (string) $analysis?->error);
        Http::assertNothingSent();
    }

    public function test_unavailable_engine_records_a_safe_failure(): void
    {
        $fixture = $this->fixtureWithPredictions();

        Http::fake([
            '*/analysis' => Http::response(['detail' => 'engine exploded'], 503),
        ]);

        $analysis = app(PredictionAnalysisService::class)->analyse($fixture);

        $this->assertSame(PredictionAnalysis::STATUS_FAILED, $analysis?->status);
        $this->assertNull($analysis?->payload);
        $this->assertNotEmpty($analysis?->error);

        // The mathematical predictions are untouched.
        $this->assertSame(2, Prediction::where('fixture_id', $fixture->id)->count());
    }

    public function test_timeout_is_handled_without_throwing(): void
    {
        $fixture = $this->fixtureWithPredictions();

        Http::fake(fn () => throw new ConnectionException('Operation timed out'));

        $analysis = app(PredictionAnalysisService::class)->analyse($fixture);

        $this->assertSame(PredictionAnalysis::STATUS_FAILED, $analysis?->status);
        $this->assertStringContainsString('unavailable', (string) $analysis?->error);
    }

    public function test_invalid_payload_is_rejected(): void
    {
        $fixture = $this->fixtureWithPredictions();

        Http::fake([
            '*/analysis' => Http::response(['source' => 'qwen', 'analysis' => 'not-json']),
        ]);

        $analysis = app(PredictionAnalysisService::class)->analyse($fixture);

        $this->assertSame(PredictionAnalysis::STATUS_FAILED, $analysis?->status);
        $this->assertSame('The analysis engine returned an unusable response.', $analysis?->error);
    }

    public function test_deterministic_fallback_response_is_stored(): void
    {
        $fixture = $this->fixtureWithPredictions();

        Http::fake([
            '*/analysis' => Http::response($this->validResponse([
                'source' => 'deterministic',
                'status' => 'fallback',
                'llm' => [
                    'attempted' => true,
                    'model' => 'qwen3:4b',
                    'latency_ms' => 120000,
                    'cached' => false,
                    'error_code' => 'timeout',
                ],
            ])),
        ]);

        $analysis = app(PredictionAnalysisService::class)->analyse($fixture);

        $this->assertSame('deterministic', $analysis?->source);
        $this->assertSame('timeout', $analysis?->payload['llm']['error_code']);
    }

    public function test_disabled_analysis_does_not_call_the_engine(): void
    {
        $fixture = $this->fixtureWithPredictions();

        config(['betly.analysis.enabled' => false]);
        Http::fake();

        $analysis = app(PredictionAnalysisService::class)->analyse($fixture);

        $this->assertNull($analysis);
        $this->assertDatabaseHas('prediction_analyses', [
            'fixture_id' => $fixture->id,
            'status' => PredictionAnalysis::STATUS_DISABLED,
        ]);
        Http::assertNothingSent();
    }

    public function test_low_quality_fixture_is_recorded_as_skipped(): void
    {
        $fixture = $this->fixtureWithPredictions();

        config(['betly.analysis.minimum_data_quality' => 0.9]);
        Http::fake();

        $analysis = app(PredictionAnalysisService::class)->analyse($fixture);

        $this->assertSame(PredictionAnalysis::STATUS_SKIPPED, $analysis?->status);
        $this->assertStringContainsString('below the analysis floor', (string) $analysis?->error);
        Http::assertNothingSent();
    }

    public function test_analysis_is_hidden_once_predictions_are_regenerated(): void
    {
        $fixture = $this->fixtureWithPredictions();

        Http::fake([
            '*/analysis' => Http::response($this->validResponse()),
        ]);

        $service = app(PredictionAnalysisService::class);
        $service->analyse($fixture);

        $this->assertNotNull($service->forFixture($fixture));

        Queue::fake();

        // A materially different probability changes the review's input hash.
        Prediction::where('fixture_id', $fixture->id)
            ->where('outcome_code', 'yes')
            ->update(['probability' => 61.5, 'generated_at' => now()->addMinutes(5)]);

        $this->assertNull($service->forFixture($fixture));

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertDontSee('AI review');
    }

    public function test_stale_analysis_is_queued_for_regeneration(): void
    {
        Queue::fake();

        $fixture = $this->fixtureWithPredictions();
        $service = app(PredictionAnalysisService::class);

        PredictionAnalysis::create([
            'fixture_id' => $fixture->id,
            'status' => PredictionAnalysis::STATUS_COMPLETED,
            'source' => 'qwen',
            'input_hash' => 'stale',
            'summary' => 'Old review.',
            'completed_at' => now()->subHour(),
        ]);

        Prediction::where('fixture_id', $fixture->id)->update(['generated_at' => now()]);

        $this->assertTrue($service->request($fixture));
        Queue::assertPushed(GeneratePredictionAnalysisJob::class, 1);
        $this->assertDatabaseHas('prediction_analyses', [
            'fixture_id' => $fixture->id,
            'status' => PredictionAnalysis::STATUS_PENDING,
        ]);
    }

    public function test_disabling_analysis_keeps_a_completed_review(): void
    {
        $fixture = $this->fixtureWithPredictions();

        Http::fake([
            '*/analysis' => Http::response($this->validResponse()),
        ]);

        $service = app(PredictionAnalysisService::class);
        $service->analyse($fixture);

        config(['betly.analysis.enabled' => false]);

        $this->assertNull($service->analyse($fixture->fresh()));
        $this->assertSame(PredictionAnalysis::STATUS_COMPLETED, $fixture->fresh()->analysis?->status);
        $this->assertNotNull($service->forFixture($fixture));
    }

    public function test_request_queues_one_job_per_fixture(): void
    {
        Queue::fake();

        $fixture = $this->fixtureWithPredictions();
        $service = app(PredictionAnalysisService::class);

        $this->assertTrue($service->request($fixture));
        $this->assertFalse($service->request($fixture));

        Queue::assertPushed(GeneratePredictionAnalysisJob::class, 1);
        $this->assertSame(1, PredictionAnalysis::where('fixture_id', $fixture->id)->count());
        $this->assertDatabaseHas('prediction_analyses', [
            'fixture_id' => $fixture->id,
            'status' => PredictionAnalysis::STATUS_PENDING,
        ]);
    }

    public function test_mobile_endpoint_returns_a_stored_analysis(): void
    {
        $fixture = $this->fixtureWithPredictions();

        Http::fake([
            '*/analysis' => Http::response($this->validResponse()),
        ]);

        app(PredictionAnalysisService::class)->analyse($fixture);

        $response = $this->getJson("/api/v1/mobile/fixtures/{$fixture->id}/analysis");

        $response->assertOk()
            ->assertJsonPath('data.fixture_id', $fixture->id)
            ->assertJsonPath('data.source', 'qwen')
            ->assertJsonPath('data.analysis.fixture_id', $fixture->id);
    }

    public function test_mobile_endpoint_queues_a_missing_analysis(): void
    {
        Queue::fake();

        $fixture = $this->fixtureWithPredictions();

        $response = $this->getJson("/api/v1/mobile/fixtures/{$fixture->id}/analysis");

        $response->assertStatus(202)
            ->assertJsonPath('data.status', 'pending');

        Queue::assertPushed(GeneratePredictionAnalysisJob::class, 1);
    }

    public function test_mobile_analysis_endpoint_is_rate_limited(): void
    {
        Queue::fake();

        $market = PredictionMarket::factory()->create([
            'code' => 'btts',
            'name' => 'Both Teams To Score',
            'is_active' => true,
        ]);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $fixture = $this->fixtureWithPredictions($market);

            $this->getJson("/api/v1/mobile/fixtures/{$fixture->id}/analysis")
                ->assertStatus(202);
        }

        $fixture = $this->fixtureWithPredictions($market);

        $this->getJson("/api/v1/mobile/fixtures/{$fixture->id}/analysis")
            ->assertStatus(429);
    }

    public function test_request_skips_sample_fixtures(): void
    {
        Queue::fake();

        $fixture = $this->fixtureWithPredictions();
        $fixture->update(['is_demo' => true]);

        $this->assertFalse(app(PredictionAnalysisService::class)->request($fixture));
        Queue::assertNothingPushed();
    }

    public function test_request_many_advances_past_fresh_reviews(): void
    {
        Queue::fake();

        $market = PredictionMarket::factory()->create([
            'code' => 'btts',
            'name' => 'Both Teams To Score',
            'is_active' => true,
        ]);

        $first = $this->fixtureWithPredictions($market);
        $second = $this->fixtureWithPredictions($market);

        $first->update(['kickoff_at' => now()->addHours(2)]);
        $second->update(['kickoff_at' => now()->addHours(3)]);

        PredictionAnalysis::create([
            'fixture_id' => $first->id,
            'status' => PredictionAnalysis::STATUS_COMPLETED,
            'source' => 'qwen',
            'input_hash' => 'fresh',
            'summary' => 'Fresh review.',
            'completed_at' => now(),
        ]);

        $queued = app(PredictionAnalysisService::class)->requestMany(1);

        $this->assertSame(1, $queued);
        $this->assertDatabaseHas('prediction_analyses', [
            'fixture_id' => $second->id,
            'status' => PredictionAnalysis::STATUS_PENDING,
        ]);

        Queue::assertPushed(GeneratePredictionAnalysisJob::class, 1);
    }

    public function test_web_fixture_page_shows_a_completed_analysis(): void
    {
        $fixture = $this->fixtureWithPredictions();

        Http::fake([
            '*/analysis' => Http::response($this->validResponse()),
        ]);

        app(PredictionAnalysisService::class)->analyse($fixture);

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee('AI review')
            ->assertSee('The model favours both teams to score.')
            ->assertSee('Both Teams To Score')
            ->assertSee('Models differ:')
            ->assertSee('Watch:');
    }

    public function test_dashboard_shows_ai_review_for_the_selected_match(): void
    {
        $fixture = $this->fixtureWithPredictions();

        Http::fake([
            '*/analysis' => Http::response($this->validResponse()),
        ]);

        app(PredictionAnalysisService::class)->analyse($fixture);

        $this->get(route('home', ['fixture' => $fixture->id]))
            ->assertOk()
            ->assertSee('AI review')
            ->assertSee('The model favours both teams to score.');
    }

    public function test_prediction_index_marks_reviewed_fixtures(): void
    {
        $fixture = $this->fixtureWithPredictions();

        Http::fake([
            '*/analysis' => Http::response($this->validResponse()),
        ]);

        app(PredictionAnalysisService::class)->analyse($fixture);

        $this->get(route('predictions.index'))
            ->assertOk()
            ->assertSee('AI review available', false);
    }

    public function test_fixture_detail_includes_a_completed_analysis(): void
    {
        $fixture = $this->fixtureWithPredictions();

        Http::fake([
            '*/analysis' => Http::response($this->validResponse()),
        ]);

        app(PredictionAnalysisService::class)->analyse($fixture);

        $response = $this->getJson("/api/v1/mobile/fixtures/{$fixture->id}");

        $response->assertOk()
            ->assertJsonPath('data.analysis.fixture_id', $fixture->id)
            ->assertJsonPath('data.analysis.source', 'qwen');
    }

    private function fixtureWithPredictions(?PredictionMarket $market = null): Fixture
    {
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);

        $market ??= PredictionMarket::factory()->create([
            'code' => 'btts',
            'name' => 'Both Teams To Score',
            'is_active' => true,
        ]);

        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'yes',
            'outcome_label' => 'Yes',
            'probability' => 54.52,
            'data_quality' => 0.72,
            'model_version' => 'betly-xgb-1.0.0',
            'is_recommended' => true,
        ]);

        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'no',
            'outcome_label' => 'No',
            'probability' => 45.48,
            'data_quality' => 0.72,
            'model_version' => 'betly-xgb-1.0.0',
            'is_recommended' => false,
        ]);

        return $fixture;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validResponse(array $overrides = []): array
    {
        return array_replace([
            'fixture_id' => 999_999,
            'status' => 'completed',
            'source' => 'qwen',
            'generated_at' => now()->toIso8601String(),
            'analysis' => [
                'fixture_id' => 999_999,
                'summary' => 'The model favours both teams to score.',
                'team_analysis' => ['home' => 'Strong at home.', 'away' => 'Scores away.'],
                'market_analysis' => [
                    [
                        'market_code' => 'btts',
                        'market_name' => 'Injected model name',
                        'assessment' => 'Both sides created chances.',
                        'confidence_note' => 'Moderate.',
                    ],
                    [
                        'market_code' => 'made_up_market',
                        'market_name' => 'Made up',
                        'assessment' => 'Should be dropped.',
                    ],
                ],
                'model_agreement' => 'Both models expect goals.',
                'model_disagreement' => ['Statistical model is less confident.'],
                'data_quality' => [
                    'status' => 'limited',
                    'missing_information' => ['Confirmed line-ups are unavailable.'],
                ],
                'risks' => ['Rotation after a midweek match.'],
                'recommended_review' => false,
                'explanation' => 'Based only on supplied form and xG.',
                'probabilities' => ['home' => 99.9],
            ],
            'evidence' => [
                'statistical' => ['home' => 48.9, 'draw' => 26.2, 'away' => 24.9],
                'machine_learning' => ['home' => 46.1, 'draw' => 27.4, 'away' => 26.5],
                'ensemble' => ['home' => 48.93, 'draw' => 26.24, 'away' => 24.83],
                'expected_goals' => ['home' => 1.62, 'away' => 1.18, 'total' => 2.8],
                'statistical_expected_goals' => ['home' => 1.61, 'away' => 1.2, 'total' => 2.81],
                'disagreement' => ['Draw probability differs by 1.2 points.'],
                'missing_information' => ['Line-ups'],
                'data_quality' => 'limited',
                'market_glossary' => ['BTTS' => 'Both teams score.'],
            ],
            'llm' => [
                'attempted' => true,
                'model' => 'qwen3:4b',
                'latency_ms' => 27_400,
                'cached' => false,
                'error_code' => null,
                'prompt_tokens' => 1538,
                'completion_tokens' => 278,
            ],
        ], $overrides);
    }
}
