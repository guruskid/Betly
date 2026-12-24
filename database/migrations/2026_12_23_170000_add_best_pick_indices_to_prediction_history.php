<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prediction_history', function (Blueprint $table): void {
            $table->index(['fixture_id', 'is_backtest', 'probability'], 'pred_history_primary_pick_idx');
            $table->index(['sport', 'is_primary', 'is_backtest', 'status'], 'pred_history_results_idx');
        });
    }

    public function down(): void
    {
        Schema::table('prediction_history', function (Blueprint $table): void {
            $table->dropIndex('pred_history_primary_pick_idx');
            $table->dropIndex('pred_history_results_idx');
        });
    }
};
