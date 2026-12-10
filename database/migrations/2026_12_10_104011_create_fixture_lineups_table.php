<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixture_lineups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('player_name');
            $table->string('player_key');
            $table->string('position', 60)->nullable();
            $table->unsignedSmallInteger('shirt_number')->nullable();
            $table->boolean('is_starter')->default(false);
            $table->boolean('is_captain')->default(false);
            $table->unsignedSmallInteger('mins_played')->nullable();
            $table->string('source', 40)->default('sportapi');
            $table->timestamps();

            $table->unique(['fixture_id', 'team_id', 'player_key']);
            $table->index(['team_id', 'fixture_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixture_lineups');
    }
};
