<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('prediction_markets')->updateOrInsert(
            ['code' => 'ht_total_points'],
            [
                'name' => '1st Half Total Points',
                'category' => 'totals',
                'description' => 'Combined first-half points in basketball.',
                'is_active' => true,
                'supports_direct_booking' => false,
                'sort_order' => 31,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    public function down(): void
    {
        DB::table('prediction_markets')->where('code', 'ht_total_points')->delete();
    }
};
