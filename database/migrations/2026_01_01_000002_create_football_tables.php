<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leagues', function (Blueprint $table) {
            $table->id();
            $table->string('provider_id')->nullable()->unique();
            $table->string('name');
            $table->string('short_name')->nullable();
            $table->string('country')->nullable();
            $table->string('logo_url')->nullable();
            $table->unsignedSmallInteger('season')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedTinyInteger('priority')->default(10);
            $table->json('external_payload')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'priority']);
            $table->index('country');
        });

        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('provider_id')->nullable()->unique();
            $table->string('name');
            $table->string('short_name', 60)->nullable();
            $table->string('slug')->unique();
            $table->string('logo_url')->nullable();
            $table->string('country')->nullable();
            $table->unsignedSmallInteger('founded')->nullable();
            $table->string('venue')->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('external_payload')->nullable();
            $table->timestamps();

            $table->index('name');
        });

        Schema::create('fixtures', function (Blueprint $table) {
            $table->id();
            $table->string('provider_id')->nullable()->unique();
            $table->foreignId('league_id')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('home_team_id')->constrained('teams')->restrictOnDelete();
            $table->foreignId('away_team_id')->constrained('teams')->restrictOnDelete();
            $table->dateTime('kickoff_at');
            $table->string('status', 20)->default('scheduled');
            $table->unsignedSmallInteger('minute')->nullable();
            $table->unsignedTinyInteger('home_score')->nullable();
            $table->unsignedTinyInteger('away_score')->nullable();
            $table->unsignedTinyInteger('ht_home_score')->nullable();
            $table->unsignedTinyInteger('ht_away_score')->nullable();
            $table->string('venue')->nullable();
            $table->string('round')->nullable();
            $table->unsignedSmallInteger('season')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->timestamp('last_synced_at')->nullable();
            $table->json('external_payload')->nullable();
            $table->timestamps();

            $table->index(['kickoff_at', 'status']);
            $table->index(['league_id', 'kickoff_at']);
            $table->index(['status', 'kickoff_at']);
            $table->index('is_featured');
        });

        Schema::create('match_statistics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_home')->default(false);
            $table->unsignedTinyInteger('possession')->nullable();
            $table->unsignedSmallInteger('shots')->nullable();
            $table->unsignedSmallInteger('shots_on_target')->nullable();
            $table->unsignedSmallInteger('shots_off_target')->nullable();
            $table->unsignedSmallInteger('corners')->nullable();
            $table->unsignedSmallInteger('yellow_cards')->nullable();
            $table->unsignedSmallInteger('red_cards')->nullable();
            $table->unsignedSmallInteger('fouls')->nullable();
            $table->unsignedSmallInteger('offsides')->nullable();
            $table->decimal('xg', 5, 2)->nullable();
            $table->unsignedSmallInteger('passes')->nullable();
            $table->decimal('pass_accuracy', 5, 2)->nullable();
            $table->timestamps();

            $table->unique(['fixture_id', 'team_id']);
        });

        Schema::create('team_form', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('league_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fixture_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('opponent_id')->nullable()->index();
            $table->dateTime('played_at');
            $table->boolean('is_home')->default(false);
            $table->char('result', 1);
            $table->unsignedTinyInteger('goals_for')->default(0);
            $table->unsignedTinyInteger('goals_against')->default(0);
            $table->unsignedTinyInteger('points')->default(0);
            $table->decimal('xg_for', 5, 2)->nullable();
            $table->decimal('xg_against', 5, 2)->nullable();
            $table->timestamps();

            $table->index(['team_id', 'played_at']);
            $table->index(['league_id', 'played_at']);
            $table->unique(['team_id', 'fixture_id']);
        });

        Schema::create('league_standings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('league_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('season');
            $table->unsignedSmallInteger('position')->nullable();
            $table->unsignedSmallInteger('played')->default(0);
            $table->unsignedSmallInteger('won')->default(0);
            $table->unsignedSmallInteger('drawn')->default(0);
            $table->unsignedSmallInteger('lost')->default(0);
            $table->unsignedSmallInteger('goals_for')->default(0);
            $table->unsignedSmallInteger('goals_against')->default(0);
            $table->unsignedSmallInteger('points')->default(0);
            $table->string('form', 20)->nullable();
            $table->timestamps();

            $table->unique(['league_id', 'team_id', 'season']);
            $table->index(['league_id', 'season', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('league_standings');
        Schema::dropIfExists('team_form');
        Schema::dropIfExists('match_statistics');
        Schema::dropIfExists('fixtures');
        Schema::dropIfExists('teams');
        Schema::dropIfExists('leagues');
    }
};
