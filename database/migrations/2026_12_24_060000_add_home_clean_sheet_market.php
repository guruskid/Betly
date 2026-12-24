<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('prediction_markets')->updateOrInsert(
            ['code' => 'home_clean_sheet'],
            [
                'name' => 'Home Team Clean Sheet',
                'category' => 'defence',
                'description' => 'Whether the home team keeps a clean sheet.',
                'is_active' => true,
                'supports_direct_booking' => true,
                'sort_order' => 37,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    public function down(): void
    {
        DB::table('prediction_markets')->where('code', 'home_clean_sheet')->delete();
    }
};
