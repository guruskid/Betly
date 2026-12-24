<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $markets = [
            ['multigoals', 'Multigoals', 'goals', 'Total match goals falling inside a range.', 50],
            ['second_half_multigoals', '2nd Half - Multigoals', 'goals', 'Second-half total goals falling inside a range.', 51],
            ['home_multigoals', 'Home Multigoals', 'goals', 'Home team goals falling inside a range.', 52],
            ['away_multigoals', 'Away Multigoals', 'goals', 'Away team goals falling inside a range.', 53],
            ['ht_double_chance', '1st Half - Double Chance', 'halftime', 'First-half double chance outcome.', 54],
            ['second_half_double_chance', '2nd Half - Double Chance', 'halftime', 'Second-half double chance outcome.', 55],
            ['home_lead_by_one', 'Home Team To Lead By 1 Goal At Any Time', 'goals', 'Whether the home team is ahead at any point.', 56],
            ['away_lead_by_one', 'Away Team To Lead By 1 Goal At Any Time', 'goals', 'Whether the away team is ahead at any point.', 57],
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
            'multigoals',
            'second_half_multigoals',
            'home_multigoals',
            'away_multigoals',
            'ht_double_chance',
            'second_half_double_chance',
            'home_lead_by_one',
            'away_lead_by_one',
        ])->delete();
    }
};
