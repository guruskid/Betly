<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Add prediction market rows for the multi-sport markets already supported
     * by the Model Intelligence engine. Existing football markets are untouched.
     */
    public function up(): void
    {
        $now = now();
        $markets = [
            ['point_spread', 'Point Spread', 'handicap', 'Basketball point-spread cover derived from the scoring-margin model.', 15],
            ['total_points', 'Total Points', 'totals', 'Combined points in basketball or rugby.', 16],
            ['team_points', 'Team Points', 'team_totals', 'Points scored by the home team in basketball or rugby.', 17],
            ['set_winner', 'Set Winner', 'set', 'Tennis set winner where set-level data is available.', 18],
            ['total_games', 'Total Games', 'totals', 'Tennis total games where game-level data is available.', 19],
            ['total_sets', 'Total Sets', 'totals', 'Tennis total sets where set-level data is available.', 20],
            ['game_handicap', 'Game Handicap', 'handicap', 'Tennis game handicap where game-level data is available.', 21],
            ['handicap', 'Handicap', 'handicap', 'Rugby handicap derived from the scoring-margin model.', 22],
            ['winning_margin', 'Winning Margin', 'handicap', 'Rugby winning margin model.', 23],
            ['puck_line', 'Puck Line', 'handicap', 'Ice hockey puck-line cover derived from the goal-margin model.', 24],
            ['total_goals', 'Total Goals', 'totals', 'Combined ice hockey goals.', 25],
            ['team_goals', 'Team Goals', 'team_totals', 'Goals scored by the home ice hockey team.', 26],
            ['innings_winner', 'Innings Winner', 'result', 'Cricket first-innings leader where innings data is available.', 27],
            ['total_runs', 'Total Runs', 'totals', 'Combined cricket runs.', 28],
            ['team_runs', 'Team Runs', 'team_totals', 'Runs scored by the home cricket team.', 29],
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
            'point_spread', 'total_points', 'team_points', 'set_winner', 'total_games',
            'total_sets', 'game_handicap', 'handicap', 'winning_margin', 'puck_line',
            'total_goals', 'team_goals', 'innings_winner', 'total_runs', 'team_runs',
        ])->delete();
    }
};
