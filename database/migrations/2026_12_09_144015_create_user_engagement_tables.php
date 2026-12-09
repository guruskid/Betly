<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('email_predictions')->default(true);
            $table->boolean('email_results')->default(true);
            $table->boolean('email_digest')->default(true);
            $table->boolean('push_predictions')->default(false);
            $table->boolean('push_results')->default(false);
            $table->boolean('responsible_play_reminders')->default(true);
            $table->unsignedSmallInteger('digest_hour')->default(8);
            $table->timestamps();
        });

        Schema::create('user_follows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->morphs('followable');
            $table->timestamps();
            $table->unique(['user_id', 'followable_type', 'followable_id'], 'user_follows_unique');
        });

        Schema::create('watched_fixtures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'fixture_id']);
        });

        Schema::create('saved_filters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->json('filters');
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });

        Schema::create('push_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            $table->text('public_key');
            $table->text('auth_token');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('login_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->boolean('successful');
            $table->timestamp('occurred_at');
            $table->index(['user_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_activities');
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('saved_filters');
        Schema::dropIfExists('watched_fixtures');
        Schema::dropIfExists('user_follows');
        Schema::dropIfExists('notification_preferences');
    }
};
