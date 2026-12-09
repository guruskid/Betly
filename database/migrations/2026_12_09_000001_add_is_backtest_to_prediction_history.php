<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prediction_history', function (Blueprint $table): void {
            // Backtest rows were scored retrospectively by the current model on
            // finished matches. They are useful for transparency but must be
            // distinguishable from picks Betly published before kick-off.
            $table->boolean('is_backtest')->default(false)->after('status');
            $table->index(['is_backtest', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('prediction_history', function (Blueprint $table): void {
            $table->dropIndex(['is_backtest', 'status']);
            $table->dropColumn('is_backtest');
        });
    }
};
