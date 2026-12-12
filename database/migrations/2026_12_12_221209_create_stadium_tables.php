<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stadium_posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('stadium_posts')->cascadeOnDelete();
            $table->foreignId('prediction_market_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20)->default('discussion');
            $table->string('emoji', 16)->nullable();
            $table->text('body')->nullable();
            $table->unsignedInteger('likes_count')->default(0);
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();

            $table->index(['fixture_id', 'created_at']);
            $table->index(['fixture_id', 'kind', 'created_at']);
            $table->index(['fixture_id', 'prediction_market_id', 'created_at'], 'stadium_posts_market_activity_index');
            $table->index('parent_id');
        });

        Schema::create('stadium_post_likes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stadium_post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['stadium_post_id', 'user_id']);
        });

        Schema::create('stadium_predictions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prediction_market_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('outcome_code', 40);
            $table->timestamps();

            $table->unique(['fixture_id', 'prediction_market_id', 'user_id'], 'stadium_predictions_unique');
            $table->index(['fixture_id', 'prediction_market_id', 'outcome_code'], 'stadium_predictions_tally_index');
        });

        Schema::create('stadium_polls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('question', 140);
            $table->boolean('is_hidden')->default(false);
            $table->timestamp('closes_at')->nullable();
            $table->timestamps();

            $table->index(['fixture_id', 'created_at']);
        });

        Schema::create('stadium_poll_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stadium_poll_id')->constrained()->cascadeOnDelete();
            $table->string('label', 80);
            $table->unsignedInteger('votes_count')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['stadium_poll_id', 'sort_order']);
        });

        Schema::create('stadium_poll_votes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stadium_poll_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stadium_poll_option_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['stadium_poll_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stadium_poll_votes');
        Schema::dropIfExists('stadium_poll_options');
        Schema::dropIfExists('stadium_polls');
        Schema::dropIfExists('stadium_predictions');
        Schema::dropIfExists('stadium_post_likes');
        Schema::dropIfExists('stadium_posts');
    }
};
