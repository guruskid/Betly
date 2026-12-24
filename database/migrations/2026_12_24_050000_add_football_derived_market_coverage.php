<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $markets = [
            ['over_under_4_5', 'Total Goals 4.5', 'goals', 'Whether five or more goals are scored.', 33],
            ['second_half_result', '2nd Half Result', 'halftime', 'The result over the second half of a football match.', 34],
            ['home_team_goals', 'Home Team Total Goals', 'team_totals', 'Goals scored by the home team.', 35],
            ['away_team_goals', 'Away Team Total Goals', 'team_totals', 'Goals scored by the away team.', 36],
            ['home_clean_sheet', 'Home Team Clean Sheet', 'defence', 'Whether the home team keeps a clean sheet.', 37],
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
            'over_under_4_5', 'second_half_result', 'home_team_goals', 'away_team_goals', 'home_clean_sheet',
        ])->delete();
    }
};
