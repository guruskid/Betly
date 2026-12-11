<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prediction_history', function (Blueprint $table): void {
            $table->boolean('is_primary')->default(false)->after('is_backtest')->index();
        });

        $groups = DB::table('prediction_history')
            ->select('fixture_id', 'is_backtest')
            ->whereNotNull('fixture_id')
            ->distinct()
            ->get();

        foreach ($groups as $group) {
            $best = DB::table('prediction_history')
                ->where('fixture_id', $group->fixture_id)
                ->where('is_backtest', $group->is_backtest)
                ->orderByDesc('probability')
                ->orderBy('id')
                ->first();

            if ($best) {
                DB::table('prediction_history')
                    ->where('id', $best->id)
                    ->update(['is_primary' => true]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('prediction_history', function (Blueprint $table): void {
            $table->dropColumn('is_primary');
        });
    }
};
