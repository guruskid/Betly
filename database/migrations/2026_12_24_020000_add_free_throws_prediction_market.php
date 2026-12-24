<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('prediction_markets')->updateOrInsert(
            ['code' => 'total_free_throws'],
            [
                'name' => 'Total Free Throws',
                'category' => 'totals',
                'description' => 'Combined free throws made by both teams.',
                'is_active' => true,
                'supports_direct_booking' => true,
                'sort_order' => 30,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    public function down(): void
    {
        DB::table('prediction_markets')->where('code', 'total_free_throws')->delete();
    }
};
