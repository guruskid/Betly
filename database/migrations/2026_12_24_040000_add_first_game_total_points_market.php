<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('prediction_markets')->updateOrInsert(
            ['code' => 'first_game_total_points'],
            [
                'name' => '1st Game Total Points',
                'category' => 'totals',
                'description' => 'Combined points in the first game of a table-tennis match.',
                'is_active' => true,
                'supports_direct_booking' => true,
                'sort_order' => 32,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    public function down(): void
    {
        DB::table('prediction_markets')->where('code', 'first_game_total_points')->delete();
    }
};
