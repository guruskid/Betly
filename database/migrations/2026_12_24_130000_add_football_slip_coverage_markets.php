<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $markets = [
            ['over_under_5_5', 'Total Goals 5.5', 'goals', 'Whether six or more goals are scored.', 59],
            ['double_chance_1up', 'Double Chance - 1UP', 'result', 'Double chance with early payout once the backed side leads by one goal.', 60],
            ['home_win_either_half', 'Home Team to Win Either Half', 'halftime', 'Home team wins either the first or the second half.', 61],
            ['away_win_either_half', 'Away Team to Win Either Half', 'halftime', 'Away team wins either the first or the second half.', 62],
            ['both_halves_under_1_5', 'Both Halves Under 1.5', 'halftime', 'Each half contains no more than one goal.', 63],
            ['draw_or_btts', 'Draw or GG', 'goals', 'Match ends in a draw or both teams score.', 64],
            ['home_win_to_nil', 'Home Team to Win to Nil', 'defence', 'Home team wins without conceding.', 65],
            ['away_win_to_nil', 'Away Team to Win to Nil', 'defence', 'Away team wins without conceding.', 66],
            ['excluded_goals_home', 'Excluded Number of Goals - Home', 'goals', 'Home team goals excluding the selected number.', 67],
            ['excluded_goals_away', 'Excluded Number of Goals - Away', 'goals', 'Away team goals excluding the selected number.', 68],
            ['excluded_goals_first_half', 'Excluded Number of Goals - First Half', 'halftime', 'First-half goals excluding the selected number.', 69],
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
            'over_under_5_5',
            'double_chance_1up',
            'home_win_either_half',
            'away_win_either_half',
            'both_halves_under_1_5',
            'draw_or_btts',
            'home_win_to_nil',
            'away_win_to_nil',
            'excluded_goals_home',
            'excluded_goals_away',
            'excluded_goals_first_half',
        ])->delete();
    }
};
