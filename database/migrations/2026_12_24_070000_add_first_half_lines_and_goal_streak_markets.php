<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $markets = [
            ['ht_over_under_0_5', 'Half-time Goals 0.5', 'halftime', 'Whether at least one goal is scored before half-time.', 38],
            ['ht_over_under_2_5', 'Half-time Goals 2.5', 'halftime', 'Whether three or more goals are scored before half-time.', 39],
            ['ht_over_under_3_5', 'Half-time Goals 3.5', 'halftime', 'Whether four or more goals are scored before half-time.', 40],
            ['home_team_streak_3', 'Home Team To Score 3 or More Goals in a Row', 'goals', 'Whether the home team scores three consecutive goals.', 41],
            ['away_team_streak_3', 'Away Team To Score 3 or More Goals in a Row', 'goals', 'Whether the away team scores three consecutive goals.', 42],
        ];

        foreach ($markets as [$code, $name, $category, $description, $sortOrder]) {
            DB::table('prediction_markets')->updateOrInsert(
                ['code' => $code],
                [
                    'name' => $name,
                    'category' => $category,
                    'description' => $description,
                    'is_active' => true,
                    'supports_direct_booking' => true,
                    'sort_order' => $sortOrder,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }
    }

    public function down(): void
    {
        DB::table('prediction_markets')->whereIn('code', [
            'ht_over_under_0_5', 'ht_over_under_2_5', 'ht_over_under_3_5',
            'home_team_streak_3', 'away_team_streak_3',
        ])->delete();
    }
};
