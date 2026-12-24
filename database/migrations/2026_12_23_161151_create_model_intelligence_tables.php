<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ml_models', function (Blueprint $table): void {
            $table->id();
            $table->string('model_id', 191)->unique();
            $table->string('algorithm', 100)->index();
            $table->string('model_type', 40)->default('market_model');
            $table->string('version', 100);
            $table->string('sport', 30)->index();
            $table->string('market', 80)->index();
            $table->json('markets')->nullable();
            $table->string('task', 30)->nullable();
            $table->string('status', 30)->default('registered')->index();
            $table->boolean('is_champion')->default(false);
            $table->boolean('is_incumbent')->default(false);
            $table->string('dataset_version', 120)->nullable();
            $table->timestamp('training_date')->nullable();
            $table->unsignedInteger('training_duration_ms')->nullable();
            $table->json('features_used')->nullable();
            $table->json('hyperparameters')->nullable();
            $table->json('validation_metrics')->nullable();
            $table->json('calibration_metrics')->nullable();
            $table->string('artifact_path')->nullable();
            $table->json('promotion_recommendation')->nullable();
            $table->json('member_ids')->nullable();
            $table->json('member_weights')->nullable();
            $table->string('approved_by')->nullable();
            $table->timestamp('promoted_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->index(['sport', 'market', 'status']);
            $table->index(['sport', 'status']);
        });

        Schema::create('ml_model_comparisons', function (Blueprint $table): void {
            $table->id();
            $table->string('comparison_id', 100)->nullable()->unique();
            $table->string('sport', 30)->index();
            $table->string('market', 80)->index();
            $table->string('task', 30)->nullable();
            $table->string('dataset_version', 120)->nullable();
            $table->unsignedInteger('samples')->default(0);
            $table->unsignedTinyInteger('folds')->nullable();
            $table->json('ranking')->nullable();
            $table->string('best_algorithm', 100)->nullable();
            $table->json('best_metrics')->nullable();
            $table->json('results')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->index(['sport', 'market', 'generated_at']);
        });

        Schema::create('ml_ensembles', function (Blueprint $table): void {
            $table->id();
            $table->string('model_id', 191)->nullable()->unique();
            $table->string('name');
            $table->string('sport', 30)->index();
            $table->string('market', 80)->index();
            $table->string('method', 60);
            $table->string('status', 30)->default('trained')->index();
            $table->json('member_ids')->nullable();
            $table->json('member_weights')->nullable();
            $table->json('validation_metrics')->nullable();
            $table->json('calibration_metrics')->nullable();
            $table->json('promotion_recommendation')->nullable();
            $table->string('artifact_path')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('ml_deployments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('deployment_id')->nullable()->index();
            $table->string('action', 40)->index();
            $table->string('sport', 30)->index();
            $table->string('market', 80)->index();
            $table->string('model_id', 191)->index();
            $table->string('previous_model_id', 191)->nullable();
            $table->string('actor')->nullable();
            $table->text('reason')->nullable();
            $table->json('validation_metrics')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['sport', 'market', 'action']);
        });

        Schema::create('ml_training_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('job_type', 40)->index();
            $table->string('sport', 30)->index();
            $table->string('market', 80)->nullable();
            $table->json('algorithms')->nullable();
            $table->json('options')->nullable();
            $table->string('dataset_version', 120)->nullable();
            $table->unsignedInteger('samples')->nullable();
            $table->string('status', 20)->default('queued')->index();
            $table->longText('logs')->nullable();
            $table->json('result')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ml_monitoring_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->string('model_id', 191)->nullable()->index();
            $table->string('sport', 30)->index();
            $table->string('market', 80)->nullable();
            $table->json('live_metrics')->nullable();
            $table->json('calibration_metrics')->nullable();
            $table->json('feature_drift')->nullable();
            $table->json('degradation')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('captured_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ml_monitoring_snapshots');
        Schema::dropIfExists('ml_training_jobs');
        Schema::dropIfExists('ml_deployments');
        Schema::dropIfExists('ml_ensembles');
        Schema::dropIfExists('ml_model_comparisons');
        Schema::dropIfExists('ml_models');
    }
};
