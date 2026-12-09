<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prediction_markets', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->string('category', 40);
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('supports_direct_booking')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['category', 'is_active']);
        });

        Schema::create('predictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prediction_market_id')->constrained()->cascadeOnDelete();
            $table->string('model_version', 60);
            $table->string('outcome_code', 40);
            $table->string('outcome_label');
            $table->decimal('probability', 5, 2);
            $table->string('confidence', 10);
            $table->text('explanation');
            $table->decimal('odds', 7, 3)->nullable();
            $table->decimal('implied_probability', 5, 2)->nullable();
            $table->decimal('value_edge', 6, 2)->nullable();
            $table->boolean('is_recommended')->default(false);
            $table->boolean('is_experimental')->default(true);
            $table->timestamp('generated_at');
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();

            $table->unique(['fixture_id', 'prediction_market_id', 'outcome_code'], 'predictions_unique_outcome');
            $table->index(['fixture_id', 'is_recommended']);
            $table->index(['prediction_market_id', 'confidence']);
            $table->index(['generated_at', 'is_recommended'], 'predictions_generated_recommended_idx');
        });

        Schema::create('prediction_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prediction_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('pending');
            $table->string('actual_outcome', 60)->nullable();
            $table->unsignedTinyInteger('home_score')->nullable();
            $table->unsignedTinyInteger('away_score')->nullable();
            $table->unsignedTinyInteger('ht_home_score')->nullable();
            $table->unsignedTinyInteger('ht_away_score')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'resolved_at']);
        });

        Schema::create('prediction_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prediction_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('fixture_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('league_id')->nullable()->constrained()->nullOnDelete();
            $table->string('fixture_label');
            $table->string('league_name')->nullable();
            $table->string('market_name');
            $table->string('market_category', 40);
            $table->string('outcome_label');
            $table->decimal('probability', 5, 2);
            $table->string('confidence', 10);
            $table->string('status', 10);
            $table->dateTime('kickoff_at');
            $table->timestamp('settled_at')->nullable();
            $table->json('snapshot');
            $table->timestamps();

            $table->index(['settled_at', 'status']);
            $table->index(['league_id', 'status']);
            $table->index(['market_category', 'status']);
        });

        Schema::create('saved_predictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prediction_id')->constrained()->cascadeOnDelete();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'prediction_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_predictions');
        Schema::dropIfExists('prediction_history');
        Schema::dropIfExists('prediction_results');
        Schema::dropIfExists('predictions');
        Schema::dropIfExists('prediction_markets');
    }
};
