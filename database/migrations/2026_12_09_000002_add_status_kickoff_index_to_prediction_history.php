<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prediction_history', function (Blueprint $table): void {
            // The history page lists settled rows newest-first, which sorted the
            // whole archive without an index once backtests were added.
            $table->index(['status', 'kickoff_at']);
        });
    }

    public function down(): void
    {
        Schema::table('prediction_history', function (Blueprint $table): void {
            $table->dropIndex(['status', 'kickoff_at']);
        });
    }
};
