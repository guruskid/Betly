<?php

namespace Database\Seeders;

use App\Models\PredictionMarket;
use Illuminate\Database\Seeder;

class PredictionMarketSeeder extends Seeder
{
    public function run(): void
    {
        $markets = [
            ['match_result', 'Match Result', 'result', 'Home win, draw or away win at full-time.', 1],
            ['double_chance', 'Double Chance', 'result', 'Two of the three full-time outcomes are covered.', 2],
            ['draw_no_bet', 'Draw No Bet', 'result', 'Stake returned if the match ends level.', 3],
            ['over_under_0_5', 'Total Goals 0.5', 'goals', 'Whether at least one goal is scored.', 4],
            ['over_under_1_5', 'Total Goals 1.5', 'goals', 'Whether two or more goals are scored.', 5],
            ['over_under_2_5', 'Total Goals 2.5', 'goals', 'Whether three or more goals are scored.', 6],
            ['over_under_3_5', 'Total Goals 3.5', 'goals', 'Whether four or more goals are scored.', 7],
            ['over_under_4_5', 'Total Goals 4.5', 'goals', 'Whether five or more goals are scored.', 33],
            ['over_under_5_5', 'Total Goals 5.5', 'goals', 'Whether six or more goals are scored.', 59],
            ['second_half_result', '2nd Half Result', 'halftime', 'The result after half-time over the second half.', 34],
            ['home_team_goals', 'Home Team Total Goals', 'team_totals', 'Goals scored by the home team.', 35],
            ['away_team_goals', 'Away Team Total Goals', 'team_totals', 'Goals scored by the away team.', 36],
            ['home_clean_sheet', 'Home Team Clean Sheet', 'defence', 'Whether the home team keeps a clean sheet.', 37],
            ['btts', 'Both Teams To Score', 'goals', 'Whether both sides score at least once.', 8],
            ['ht_result', 'Half-time Result', 'halftime', 'The result after the first 45 minutes.', 9],
            ['ht_over_under_1_5', 'Half-time Goals 1.5', 'halftime', 'Whether two or more goals are scored before half-time.', 10],
            ['ht_over_under_0_5', 'Half-time Goals 0.5', 'halftime', 'Whether at least one goal is scored before half-time.', 38],
            ['ht_over_under_2_5', 'Half-time Goals 2.5', 'halftime', 'Whether three or more goals are scored before half-time.', 39],
            ['ht_over_under_3_5', 'Half-time Goals 3.5', 'halftime', 'Whether four or more goals are scored before half-time.', 40],
            ['home_team_streak_3', 'Home Team To Score 3 or More Goals in a Row', 'goals', 'Whether the home team scores three consecutive goals.', 41],
            ['away_team_streak_3', 'Away Team To Score 3 or More Goals in a Row', 'goals', 'Whether the away team scores three consecutive goals.', 42],
            ['highest_scoring_half', 'Highest Scoring Half', 'halftime', 'Whether the first half, second half or neither scores more goals.', 43],
            ['any_team_streak_3', 'Any Team To Score 3 or More Goals in a Row', 'goals', 'Whether either team scores three consecutive goals.', 44],
            ['home_or_over_2_5', 'Home or Over 2.5', 'goals', 'Home win or three or more total goals.', 45],
            ['draw_or_over_2_5', 'Draw or Over 2.5', 'goals', 'Draw or three or more total goals.', 46],
            ['away_or_over_2_5', 'Away or Over 2.5', 'goals', 'Away win or three or more total goals.', 47],
            ['double_chance_under_4_5', 'Double Chance & Under 4.5', 'result', 'Double chance outcome combined with under 4.5 total goals.', 48],
            ['double_chance_over_4_5', 'Double Chance & Over 4.5', 'result', 'Double chance outcome combined with over 4.5 total goals.', 49],
            ['ht_double_chance', '1st Half - Double Chance', 'halftime', 'First-half double chance outcome.', 54],
            ['second_half_double_chance', '2nd Half - Double Chance', 'halftime', 'Second-half double chance outcome.', 55],
            ['multigoals', 'Multigoals', 'goals', 'Total match goals falling inside a range.', 50],
            ['second_half_multigoals', '2nd Half - Multigoals', 'goals', 'Second-half total goals falling inside a range.', 51],
            ['home_multigoals', 'Home Multigoals', 'goals', 'Home team goals falling inside a range.', 52],
            ['away_multigoals', 'Away Multigoals', 'goals', 'Away team goals falling inside a range.', 53],
            ['home_lead_by_one', 'Home Team To Lead By 1 Goal At Any Time', 'goals', 'Whether the home team is ahead at any point.', 56],
            ['away_lead_by_one', 'Away Team To Lead By 1 Goal At Any Time', 'goals', 'Whether the away team is ahead at any point.', 57],
            ['first_leg_checkout_total', '1st Leg Checkout Total', 'legs', 'Winning checkout score in the first leg of a darts match.', 58],
            ['total_rounds', 'Total Rounds', 'totals', 'Over/under the scheduled fight round total.', 70],
            ['fight_goes_distance', 'Will the Fight Go the Distance', 'fight', 'Whether the fight reaches the final bell.', 71],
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
            ['htft', 'Half-time / Full-time', 'halftime', 'The half-time result combined with the full-time result.', 11],
            ['correct_score', 'Correct Score', 'score', 'The most plausible final scorelines from the goal model.', 12],
            ['corners_over_under', 'Total Corners', 'corners', 'Over/under the match corner line, where reliable data exists.', 13],
            ['cards_over_under', 'Total Cards', 'cards', 'Over/under the match card line, where reliable data exists.', 14],
            ['point_spread', 'Point Spread', 'handicap', 'Basketball point-spread cover derived from the scoring-margin model.', 15],
            ['total_points', 'Total Points', 'totals', 'Combined points in basketball or rugby.', 16],
            ['team_points', 'Team Points', 'team_totals', 'Points scored by the home team in basketball or rugby.', 17],
            ['total_free_throws', 'Total Free Throws', 'totals', 'Combined free throws made by both teams.', 30],
            ['ht_total_points', '1st Half Total Points', 'totals', 'Combined first-half points in basketball.', 31],
            ['first_game_total_points', '1st Game Total Points', 'totals', 'Combined points in the first game of a table-tennis match.', 32],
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
            PredictionMarket::updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'category' => $category,
                    'description' => $description,
                    'is_active' => true,
                    'supports_direct_booking' => ! in_array($code, ['corners_over_under', 'cards_over_under', 'ht_total_points'], true),
                    'sort_order' => $sortOrder,
                ],
            );
        }
    }
}
