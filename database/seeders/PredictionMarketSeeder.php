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
            ['btts', 'Both Teams To Score', 'goals', 'Whether both sides score at least once.', 8],
            ['ht_result', 'Half-time Result', 'halftime', 'The result after the first 45 minutes.', 9],
            ['ht_over_under_1_5', 'Half-time Goals 1.5', 'halftime', 'Whether two or more goals are scored before half-time.', 10],
            ['htft', 'Half-time / Full-time', 'halftime', 'The half-time result combined with the full-time result.', 11],
            ['correct_score', 'Correct Score', 'score', 'The most plausible final scorelines from the goal model.', 12],
            ['corners_over_under', 'Total Corners', 'corners', 'Over/under the match corner line, where reliable data exists.', 13],
            ['cards_over_under', 'Total Cards', 'cards', 'Over/under the match card line, where reliable data exists.', 14],
        ];

        foreach ($markets as [$code, $name, $category, $description, $sortOrder]) {
            PredictionMarket::updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'category' => $category,
                    'description' => $description,
                    'is_active' => true,
                    'supports_direct_booking' => ! in_array($code, ['corners_over_under', 'cards_over_under'], true),
                    'sort_order' => $sortOrder,
                ],
            );
        }
    }
}
