<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('prediction_markets')->updateOrInsert(
            ['code' => 'any_team_streak_3'],
            [
                'name' => 'Any Team To Score 3 or More Goals in a Row',
                'category' => 'goals',
                'description' => 'Whether either team scores three consecutive goals.',
                'is_active' => true,
                'supports_direct_booking' => true,
                'sort_order' => 44,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    public function down(): void
    {
        DB::table('prediction_markets')->where('code', 'any_team_streak_3')->delete();
    }
};
