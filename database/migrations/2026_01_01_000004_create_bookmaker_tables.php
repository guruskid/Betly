<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookmaker_integrations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug', 40)->unique();
            $table->string('driver', 60);
            $table->string('logo_url')->nullable();
            $table->string('website_url');
            $table->string('betting_url')->nullable();
            $table->string('api_base_url')->nullable();
            $table->text('api_key')->nullable();
            $table->text('api_secret')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->boolean('supports_direct_booking')->default(false);
            $table->json('configuration')->nullable();
            $table->timestamp('last_tested_at')->nullable();
            $table->string('last_test_status', 30)->nullable();
            $table->timestamps();
        });

        Schema::create('betting_slips', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('bookmaker_integration_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('draft');
            $table->string('code')->nullable();
            $table->string('code_status', 20)->default('unavailable');
            $table->timestamp('code_generated_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedSmallInteger('selections_count')->default(0);
            $table->decimal('total_odds', 10, 3)->nullable();
            $table->string('share_token', 64)->unique();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('betting_slip_selections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('betting_slip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prediction_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('fixture_id')->nullable()->constrained()->nullOnDelete();
            $table->string('home_team_name');
            $table->string('away_team_name');
            $table->string('league_name')->nullable();
            $table->string('market_name');
            $table->string('outcome_label');
            $table->decimal('probability', 5, 2);
            $table->decimal('odds', 7, 3)->nullable();
            $table->dateTime('kickoff_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['betting_slip_id', 'sort_order']);
        });

        Schema::create('bookmaker_booking_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('betting_slip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bookmaker_integration_id')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->string('code');
            $table->string('status', 20);
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->timestamp('generated_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['bookmaker_integration_id', 'generated_at'], 'booking_codes_bookmaker_generated_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookmaker_booking_codes');
        Schema::dropIfExists('betting_slip_selections');
        Schema::dropIfExists('betting_slips');
        Schema::dropIfExists('bookmaker_integrations');
    }
};
