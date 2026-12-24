<?php

namespace Tests\Feature;

use App\Enums\PredictionConfidence;
use App\Enums\PredictionStatus;
use App\Jobs\TrainModelCandidatesJob;
use App\Models\AuditLog;
use App\Models\Fixture;
use App\Models\League;
use App\Models\MlDeployment;
use App\Models\MlEnsemble;
use App\Models\MlModel;
use App\Models\MlModelComparison;
use App\Models\MlMonitoringSnapshot;
use App\Models\MlTrainingJob;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Intelligence\ModelIntelligenceService;
use App\Services\Prediction\TrainingDatasetBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Tests\TestCase;

class ModelIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_model_intelligence_dashboard_and_monitoring_pages(): void
    {
        $this->seed();
        $admin = $this->admin();

        $model = MlModel::factory()->production()->create([
            'model_id' => 'ml-football-match_result-xgboost-abc123',
            'sport' => 'football',
            'market' => 'match_result',
            'algorithm' => 'xgboost',
        ]);
        MlModelComparison::factory()->create();
        MlEnsemble::factory()->create(['model_id' => $model->model_id]);
        MlDeployment::factory()->create();
        MlTrainingJob::factory()->create();
        MlMonitoringSnapshot::factory()->create(['model_id' => $model->model_id]);

        $this->actingAs($admin)
            ->get(route('admin.intelligence.index'))
            ->assertOk()
            ->assertSee('Model intelligence')
            ->assertSee('Model registry &amp; comparisons', false)
            ->assertSee('Algorithm comparison')
            ->assertSee('Training management')
            ->assertSee('Ensemble management')
            ->assertSee('Deployment management')
            ->assertSee('Production monitoring')
            ->assertSee($model->model_id);

        $this->actingAs($admin)
            ->get(route('admin.intelligence.monitor'))
            ->assertOk()
            ->assertSee('Model monitoring')
            ->assertSee($model->model_id)
            ->assertSee('Degradation:');

        $this->actingAs($admin)->get(route('admin.intelligence.index', ['sport' => 'basketball']))
            ->assertOk()
            ->assertDontSee($model->model_id);
    }

    public function test_non_admins_and_guests_cannot_access_model_intelligence_actions(): void
    {
        $this->seed();
        $member = User::factory()->create(['role_id' => Role::where('slug', Role::USER)->value('id')]);
        $challenger = MlModel::factory()->create(['status' => MlModel::STATUS_CHALLENGER]);
        Http::fake();

        $this->get(route('admin.intelligence.index'))->assertRedirect(route('login'));
        $this->actingAs($member)->get(route('admin.intelligence.index'))->assertForbidden();
        $this->actingAs($member)->get(route('admin.intelligence.monitor'))->assertForbidden();
        $this->actingAs($member)->post(route('admin.intelligence.sync'))->assertForbidden();
        $this->actingAs($member)->post(route('admin.intelligence.promote'), ['model_id' => $challenger->model_id])->assertForbidden();
        $this->actingAs($member)->post(route('admin.intelligence.train'), ['sport' => 'football', 'market' => 'match_result'])->assertForbidden();

        Http::assertNothingSent();
        $this->assertDatabaseHas('ml_models', ['model_id' => $challenger->model_id, 'status' => MlModel::STATUS_CHALLENGER]);
        $this->assertSame(0, AuditLog::whereIn('action', ['ml.model.promoted', 'ml.registry.synced'])->count());
    }

    public function test_admin_sync_mirrors_models_comparisons_ensembles_deployments_and_monitoring(): void
    {
        $this->seed();
        $admin = $this->admin();
        $this->fakeIntelligenceEngine();

        $this->actingAs($admin)
            ->post(route('admin.intelligence.sync'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('ml_models', [
            'model_id' => 'legacy:football:betly-xgb-2.0.0',
            'algorithm' => 'xgboost',
            'model_type' => 'legacy_bundle',
            'status' => MlModel::STATUS_PRODUCTION,
            'sport' => 'football',
            'market' => 'match_result',
        ]);
        $this->assertDatabaseHas('ml_models', [
            'model_id' => 'ensemble-football-match_result-weighted-abc',
            'model_type' => 'ensemble',
        ]);
        $this->assertDatabaseHas('ml_model_comparisons', [
            'comparison_id' => 'cmp_test_1',
            'sport' => 'football',
            'best_algorithm' => 'xgboost',
        ]);
        $this->assertDatabaseHas('ml_ensembles', [
            'model_id' => 'ensemble-football-match_result-weighted-abc',
            'method' => 'weighted_probability_average',
        ]);
        $this->assertDatabaseHas('ml_deployments', [
            'deployment_id' => 12,
            'action' => 'promote',
            'model_id' => 'ml-football-match_result-xgboost-abc123',
        ]);
        $this->assertDatabaseHas('ml_monitoring_snapshots', [
            'model_id' => 'legacy:football:betly-xgb-2.0.0',
            'sport' => 'football',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'ml.registry.synced',
        ]);
        $this->assertNotEmpty(json_decode((string) SystemSetting::get('ml.catalog'), true));
    }

    public function test_training_job_is_dispatched_queued_audited_and_completed(): void
    {
        $this->seed();
        $admin = $this->admin();
        $this->fakeDataset(45);
        $this->fakeIntelligenceEngine();

        $this->actingAs($admin)
            ->post(route('admin.intelligence.train'), [
                'sport' => 'football',
                'market' => 'match_result',
                'algorithms' => ['xgboost', 'logistic_regression'],
                'notes' => 'feature validation',
                'min_eval_samples' => 20,
                'calibration_method' => 'platt',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $job = MlTrainingJob::query()->latest('id')->firstOrFail();
        $this->assertSame('candidates', $job->job_type);
        $this->assertSame(MlTrainingJob::STATUS_COMPLETED, $job->status);
        $this->assertSame(45, $job->samples);
        $this->assertSame(2, (int) ($job->result['trained'] ?? 0));
        $this->assertSame(['xgboost', 'logistic_regression'], $job->algorithms);
        $this->assertSame('platt', $job->options['calibration_method'] ?? null);

        $this->assertDatabaseHas('ml_models', ['model_id' => 'ml-football-match_result-xgboost-abc123']);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'ml.training.dispatched',
        ]);
    }

    public function test_comparison_and_ensemble_jobs_are_dispatched_and_persisted(): void
    {
        $this->seed();
        $admin = $this->admin();
        $this->fakeDataset(60);
        $this->fakeIntelligenceEngine();

        $this->actingAs($admin)
            ->post(route('admin.intelligence.compare'), [
                'sport' => 'football',
                'market' => 'match_result',
                'algorithms' => ['xgboost', 'logistic_regression'],
                'folds' => 3,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $comparisonJob = MlTrainingJob::query()->where('job_type', 'comparison')->latest('id')->firstOrFail();
        $this->assertSame(MlTrainingJob::STATUS_COMPLETED, $comparisonJob->status);
        $this->assertSame(60, $comparisonJob->samples);
        $this->assertDatabaseHas('ml_model_comparisons', ['comparison_id' => 'cmp_test_1']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ml.comparison.dispatched']);

        MlModel::factory()->create([
            'model_id' => 'ml-football-match_result-xgboost-x1',
            'status' => MlModel::STATUS_CHALLENGER,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.intelligence.ensembles'), [
                'name' => 'Football 1X2 blend',
                'sport' => 'football',
                'market' => 'match_result',
                'method' => 'weighted_probability_average',
                'member_ids' => ['ml-football-match_result-xgboost-x1', 'ml-football-match_result-logistic_regression-x2'],
                'min_eval_samples' => 20,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $ensembleJob = MlTrainingJob::query()->where('job_type', 'ensemble')->latest('id')->firstOrFail();
        $this->assertSame(MlTrainingJob::STATUS_COMPLETED, $ensembleJob->status);
        $this->assertSame('weighted_probability_average', $ensembleJob->options['method'] ?? null);
        $this->assertDatabaseHas('ml_ensembles', ['model_id' => 'ensemble-football-match_result-weighted-abc']);
        $this->assertDatabaseHas('ml_models', ['model_id' => 'ensemble-football-match_result-weighted-abc', 'model_type' => 'ensemble']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ml.ensemble.dispatched']);
    }

    public function test_admin_can_promote_reject_and_roll_back_models_with_audit_trail(): void
    {
        $this->seed();
        $admin = $this->admin();
        $this->fakeIntelligenceEngine();

        $challenger = MlModel::factory()->create([
            'model_id' => 'ml-football-match_result-logistic-v2',
            'status' => MlModel::STATUS_CHALLENGER,
            'promotion_recommendation' => ['recommended' => true, 'reasons' => ['Validated improvement.']],
        ]);
        MlModel::factory()->production()->legacy()->create([
            'model_id' => 'legacy:football:betly-xgb-2.0.0',
            'version' => 'betly-xgb-2.0.0',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.intelligence.promote'), [
                'model_id' => $challenger->model_id,
                'reason' => 'Approved after validation review',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $challenger->refresh();
        $this->assertSame(MlModel::STATUS_PRODUCTION, $challenger->status);
        $this->assertTrue($challenger->is_champion);
        $this->assertSame($admin->email, $challenger->approved_by);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'ml.model.promoted',
            'auditable_id' => $challenger->id,
        ]);
        Http::assertSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/intelligence/promote')
            && $request->method() === 'POST'
            && $request['model_id'] === $challenger->model_id
            && $request['approved_by'] === $admin->email);

        $rejected = MlModel::factory()->create([
            'model_id' => 'ml-football-match_result-ridge-v3',
            'status' => MlModel::STATUS_CHALLENGER,
        ]);
        $this->actingAs($admin)
            ->post(route('admin.intelligence.reject'), [
                'model_id' => $rejected->model_id,
                'reason' => 'Calibration failed',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame(MlModel::STATUS_DEPRECATED, $rejected->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ml.model.rejected']);

        $this->actingAs($admin)
            ->post(route('admin.intelligence.rollback'), [
                'sport' => 'football',
                'market' => 'match_result',
                'reason' => 'Rollback after incident',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('ml_models', [
            'model_id' => 'legacy:football:betly-xgb-2.0.0',
            'status' => MlModel::STATUS_PRODUCTION,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ml.model.rolled_back']);
    }

    public function test_promotion_gate_or_engine_rejection_shows_error_without_changing_local_status(): void
    {
        $this->seed();
        $admin = $this->admin();
        Http::fake([
            '*/intelligence/promote' => Http::response(['detail' => 'Model cannot be promoted: insufficient samples.'], 422),
        ]);

        $challenger = MlModel::factory()->create([
            'model_id' => 'ml-football-match_result-invalid-v1',
            'status' => MlModel::STATUS_CHALLENGER,
            'promotion_recommendation' => ['recommended' => false, 'reasons' => ['Insufficient samples.']],
        ]);

        $this->actingAs($admin)
            ->from(route('admin.intelligence.index'))
            ->post(route('admin.intelligence.promote'), ['model_id' => $challenger->model_id])
            ->assertRedirect(route('admin.intelligence.index'))
            ->assertSessionHas('error');

        $this->assertSame(MlModel::STATUS_CHALLENGER, $challenger->fresh()->status);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'ml.model.promoted']);
    }

    public function test_admin_can_cancel_queued_or_running_jobs_but_not_completed_ones(): void
    {
        $this->seed();
        $admin = $this->admin();
        $job = MlTrainingJob::factory()->create(['status' => MlTrainingJob::STATUS_RUNNING]);

        $this->actingAs($admin)
            ->post(route('admin.intelligence.jobs.cancel', $job))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(MlTrainingJob::STATUS_FAILED, $job->fresh()->status);
        $this->assertSame('Cancelled by administrator.', $job->fresh()->error);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ml.job.cancelled']);

        $completed = MlTrainingJob::factory()->create(['status' => MlTrainingJob::STATUS_COMPLETED]);
        $this->actingAs($admin)
            ->from(route('admin.intelligence.index'))
            ->post(route('admin.intelligence.jobs.cancel', $completed))
            ->assertRedirect(route('admin.intelligence.index'))
            ->assertSessionHas('error');
        $this->assertSame(MlTrainingJob::STATUS_COMPLETED, $completed->fresh()->status);
    }

    public function test_live_feedback_is_computed_and_pushed_to_engine_monitoring(): void
    {
        $this->seed();
        $model = MlModel::factory()->production()->create([
            'model_id' => 'ml-basketball-match_result-xgb-monitor',
            'sport' => 'basketball',
            'market' => 'match_result',
            'version' => '1.0.0',
        ]);

        $league = League::factory()->create(['sport' => 'basketball']);
        $market = PredictionMarket::query()->where('code', 'match_result')->firstOrFail();

        foreach ([PredictionStatus::Won, PredictionStatus::Lost] as $index => $status) {
            $fixture = Fixture::factory()->finished(112, 104)->create([
                'league_id' => $league->id,
                'sport' => 'basketball',
            ]);
            $prediction = Prediction::factory()->create([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'model_version' => '1.0.0 ('.$model->model_id.')',
                'probability' => 80,
            ]);

            PredictionHistory::create([
                'prediction_id' => $prediction->id,
                'fixture_id' => $fixture->id,
                'league_id' => $league->id,
                'sport' => 'basketball',
                'fixture_label' => $fixture->fixtureLabel(),
                'league_name' => $league->name,
                'market_name' => $market->name,
                'market_category' => $market->category,
                'outcome_label' => 'Home Win',
                'probability' => 80,
                'confidence' => PredictionConfidence::High->value,
                'status' => $status->value,
                'kickoff_at' => now()->subHours(4),
                'settled_at' => now()->subHours(2 - $index),
                'snapshot' => ['probability' => 80],
            ]);
        }

        $service = app(ModelIntelligenceService::class);
        $feedback = $service->liveFeedback($model);

        $this->assertNotNull($feedback);
        $this->assertSame(2, $feedback['samples']);
        $this->assertSame(0.5, $feedback['accuracy']);
        $this->assertGreaterThan(0, $feedback['log_loss']);
        $this->assertGreaterThan(0, $feedback['brier_score']);

        $this->fakeIntelligenceEngine();
        $result = $service->syncMonitoring();

        $this->assertSame(1, $result['snapshots']);
        $this->assertSame(1, $result['feedback_models']);
        $this->assertDatabaseHas('ml_monitoring_snapshots', ['model_id' => 'legacy:football:betly-xgb-2.0.0']);
        Http::assertSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/intelligence/feedback')
            && $request['model_id'] === $model->model_id
            && $request['rows'][0]['samples'] === 2);
    }

    public function test_scheduled_retrain_command_dispatches_challenger_jobs_without_overwriting_production(): void
    {
        $this->seed();
        Queue::fake();
        $production = MlModel::factory()->production()->legacy()->create([
            'model_id' => 'legacy:football:betly-xgb-2.0.0',
        ]);

        $this->artisan('betly:model-intelligence-retrain', [
            '--sports' => 'football,basketball',
            '--market' => 'match_result',
            '--algorithms' => 'xgboost,logistic_regression',
        ])->assertExitCode(0);

        Queue::assertPushed(TrainModelCandidatesJob::class, 2);
        $this->assertSame(2, MlTrainingJob::query()->where('status', MlTrainingJob::STATUS_QUEUED)->count());
        $this->assertSame(MlModel::STATUS_PRODUCTION, $production->fresh()->status);
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role_id' => Role::where('slug', Role::ADMIN)->value('id'),
            'email_verified_at' => now(),
        ]);
    }

    private function fakeDataset(int $count): void
    {
        $matches = array_map(
            fn (int $index): array => ['fixture_id' => 1000 + $index, 'kickoff_at' => now()->subDays($index + 1)->toIso8601String()],
            range(1, $count),
        );

        $this->mock(TrainingDatasetBuilder::class, function (MockInterface $mock) use ($matches): void {
            $mock->shouldReceive('build')->andReturn(['matches' => $matches, 'demo' => false]);
        });
    }

    private function fakeIntelligenceEngine(): void
    {
        $productionModel = [
            'model_id' => 'legacy:football:betly-xgb-2.0.0',
            'algorithm' => 'xgboost',
            'model_type' => 'legacy_bundle',
            'version' => 'betly-xgb-2.0.0',
            'sport' => 'football',
            'market' => 'match_result',
            'markets' => ['match_result'],
            'task' => 'classification',
            'status' => 'production',
            'is_champion' => true,
            'is_incumbent' => true,
            'validation_metrics' => ['outcome_accuracy' => 0.51, 'outcome_log_loss' => 1.01, 'brier_score' => 0.62],
            'calibration_metrics' => ['method' => 'legacy_blend'],
            'artifact_path' => 'model.joblib',
            'promotion_recommendation' => ['recommended' => true, 'reasons' => ['Incumbent model.']],
        ];

        $candidateModel = [
            'model_id' => 'ml-football-match_result-xgboost-abc123',
            'algorithm' => 'xgboost',
            'model_type' => 'market_model',
            'version' => '1.0.0',
            'sport' => 'football',
            'market' => 'match_result',
            'markets' => ['match_result'],
            'task' => 'classification',
            'status' => 'challenger',
            'is_champion' => false,
            'is_incumbent' => false,
            'dataset_version' => 'ds_abc',
            'training_duration_ms' => 1200,
            'features_used' => ['home_win_rate'],
            'hyperparameters' => ['n_estimators' => 140],
            'validation_metrics' => ['samples' => 40, 'accuracy' => 0.58, 'log_loss' => 0.94, 'brier_score' => 0.55, 'calibration_error' => 0.04],
            'calibration_metrics' => ['method' => 'platt', 'ece_after' => 0.04],
            'artifact_path' => 'models/football/match_result/abc.joblib',
            'promotion_recommendation' => ['recommended' => true, 'reasons' => ['Improved log loss + Brier.']],
            'approved_by' => null,
        ];

        $ensembleModel = [
            'model_id' => 'ensemble-football-match_result-weighted-abc',
            'algorithm' => 'ensemble:weighted_probability_average',
            'model_type' => 'ensemble',
            'ensemble_method' => 'weighted_probability_average',
            'name' => 'Football blend',
            'version' => '1.0.0',
            'sport' => 'football',
            'market' => 'match_result',
            'markets' => ['match_result'],
            'task' => 'classification',
            'status' => 'challenger',
            'member_ids' => ['legacy:football:betly-xgb-2.0.0', 'ml-football-match_result-xgboost-abc123'],
            'member_weights' => ['legacy:football:betly-xgb-2.0.0' => 0.5, 'ml-football-match_result-xgboost-abc123' => 0.5],
            'validation_metrics' => ['samples' => 40, 'log_loss' => 0.91, 'brier_score' => 0.53],
            'calibration_metrics' => ['method' => 'weighted_average'],
            'artifact_path' => 'models/football/match_result/ensemble.joblib',
            'promotion_recommendation' => ['recommended' => true, 'reasons' => ['Improved on best component.']],
        ];

        $comparison = [
            'id' => 'cmp_test_1',
            'sport' => 'football',
            'market' => 'match_result',
            'task' => 'classification',
            'dataset_version' => 'ds_abc',
            'samples' => 120,
            'folds' => 4,
            'ranking' => ['xgboost', 'logistic_regression'],
            'best_algorithm' => 'xgboost',
            'best_metrics' => ['log_loss' => 0.94, 'brier_score' => 0.55],
            'algorithms' => [
                ['algorithm' => 'xgboost', 'rank' => 1, 'metrics' => ['log_loss' => 0.94, 'brier_score' => 0.55]],
                ['algorithm' => 'logistic_regression', 'rank' => 2, 'metrics' => ['log_loss' => 0.97, 'brier_score' => 0.57]],
            ],
            'generated_at' => now()->toIso8601String(),
        ];

        $promotedModel = array_merge($candidateModel, [
            'status' => 'production',
            'is_champion' => true,
            'approved_by' => 'admin@betly.test',
            'promoted_at' => now()->toIso8601String(),
        ]);

        $rejectedModel = array_merge($candidateModel, [
            'model_id' => 'ml-football-match_result-ridge-v3',
            'status' => 'deprecated',
        ]);

        $rollbackModel = array_merge($productionModel, ['status' => 'production', 'is_champion' => true]);

        $deployments = [
            [
                'id' => 12,
                'action' => 'promote',
                'sport' => 'football',
                'market' => 'match_result',
                'model_id' => 'ml-football-match_result-xgboost-abc123',
                'previous_model_id' => 'legacy:football:betly-xgb-2.0.0',
                'actor' => 'admin@betly.test',
                'reason' => 'Validated improvement.',
                'decided_at' => now()->toIso8601String(),
            ],
        ];

        Http::fake(function (ClientRequest $request) use ($productionModel, $candidateModel, $ensembleModel, $comparison, $rejectedModel, $rollbackModel, $deployments) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $method = $request->method();

            if (str_ends_with($path, '/intelligence/overview')) {
                return Http::response([
                    'overview' => ['total_models' => 2, 'production_models' => 1],
                    'sports' => ['sports' => ['football' => ['code' => 'football', 'label' => 'Football', 'markets' => []]]],
                    'algorithms' => [
                        ['key' => 'xgboost', 'label' => 'XGBoost', 'family' => 'gradient_boosting', 'tasks' => ['classification', 'regression'], 'available' => true],
                        ['key' => 'lightgbm', 'label' => 'LightGBM', 'family' => 'gradient_boosting', 'tasks' => ['classification', 'regression'], 'available' => false, 'availability_reason' => 'Optional dependency lightgbm is not installed.'],
                    ],
                ]);
            }

            if (str_ends_with($path, '/intelligence/registry')) {
                return Http::response([
                    'models' => [$productionModel, $candidateModel, $ensembleModel],
                    'count' => 3,
                    'overview' => ['total_models' => 3, 'production_models' => 1],
                    'generated_at' => now()->toIso8601String(),
                ]);
            }

            if (str_ends_with($path, '/intelligence/comparisons')) {
                return Http::response(['comparisons' => [$comparison], 'count' => 1]);
            }

            if (str_ends_with($path, '/intelligence/deployments')) {
                return Http::response(['deployments' => $deployments, 'count' => count($deployments)]);
            }

            if (str_ends_with($path, '/intelligence/monitor')) {
                return Http::response([
                    'overview' => ['total_models' => 3, 'production_models' => 1, 'failed_models' => 0],
                    'monitoring' => [[
                        'model_id' => 'legacy:football:betly-xgb-2.0.0',
                        'algorithm' => 'xgboost',
                        'version' => 'betly-xgb-2.0.0',
                        'sport' => 'football',
                        'market' => 'match_result',
                        'model_type' => 'legacy_bundle',
                        'validation_metrics' => ['outcome_log_loss' => 1.01, 'brier_score' => 0.62],
                        'calibration_metrics' => ['method' => 'legacy_blend'],
                        'live_metrics' => ['samples' => 40, 'accuracy' => 0.5, 'log_loss' => 1.02, 'brier_score' => 0.63],
                        'degradation' => ['status' => 'healthy', 'degraded' => false, 'reasons' => []],
                        'feature_drift' => ['available' => true, 'status' => 'stable', 'sample_size' => 40, 'max_psi' => 0.05, 'max_z_shift' => 0.30, 'features' => []],
                        'data_drift' => ['status' => 'stable', 'available' => true, 'observations' => 40],
                    ]],
                    'challengers' => [],
                    'comparisons' => [$comparison],
                    'deployments' => $deployments,
                    'generated_at' => now()->toIso8601String(),
                ]);
            }

            if (str_ends_with($path, '/intelligence/feedback')) {
                return Http::response(['result' => ['stored' => 1]]);
            }

            if (str_ends_with($path, '/intelligence/candidates')) {
                return Http::response([
                    'sport' => 'football',
                    'market' => 'match_result',
                    'task' => 'classification',
                    'trained' => 2,
                    'errors' => [],
                    'results' => [
                        ['model_id' => $candidateModel['model_id'], 'algorithm' => 'xgboost', 'version' => '1.0.0', 'status' => 'challenger', 'validation_metrics' => $candidateModel['validation_metrics'], 'promotion_recommendation' => $candidateModel['promotion_recommendation']],
                        ['model_id' => 'ml-football-match_result-logistic-x2', 'algorithm' => 'logistic_regression', 'version' => '1.0.0', 'status' => 'challenger', 'validation_metrics' => $candidateModel['validation_metrics'], 'promotion_recommendation' => $candidateModel['promotion_recommendation']],
                    ],
                ]);
            }

            if (str_ends_with($path, '/intelligence/compare')) {
                return Http::response(['comparison' => $comparison]);
            }

            if (str_ends_with($path, '/intelligence/ensembles')) {
                return Http::response(['ensemble' => $ensembleModel]);
            }

            $jsonBody = json_decode($request->body(), true);
            $jsonBody = is_array($jsonBody) ? $jsonBody : [];

            if (str_ends_with($path, '/intelligence/promote')) {
                return Http::response([
                    'model' => array_merge($candidateModel, [
                        'model_id' => $jsonBody['model_id'] ?? $candidateModel['model_id'],
                        'status' => 'production',
                        'is_champion' => true,
                        'approved_by' => $jsonBody['approved_by'] ?? null,
                        'promoted_at' => now()->toIso8601String(),
                    ]),
                    'overview' => ['total_models' => 3],
                ]);
            }

            if (str_ends_with($path, '/intelligence/reject')) {
                return Http::response([
                    'model' => array_merge($candidateModel, [
                        'model_id' => $jsonBody['model_id'] ?? $rejectedModel['model_id'],
                        'status' => 'deprecated',
                        'is_champion' => false,
                    ]),
                ]);
            }

            if (str_ends_with($path, '/intelligence/rollback')) {
                return Http::response(['model' => $rollbackModel, 'overview' => ['total_models' => 3]]);
            }

            return Http::response(['ok' => true, 'method' => $method]);
        });
    }
}
