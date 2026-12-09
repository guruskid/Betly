<?php

namespace App\Support;

class MarketUi
{
    /**
     * @return array<string, string>
     */
    public static function iconMap(): array
    {
        return [
            'match_result' => 'target',
            'double_chance' => 'shield',
            'draw_no_bet' => 'scale',
            'over_under_0_5' => 'goal',
            'over_under_1_5' => 'goal',
            'over_under_2_5' => 'goal',
            'over_under_3_5' => 'goal',
            'btts' => 'crosshair',
            'ht_result' => 'clock',
            'ht_over_under_1_5' => 'clock',
            'htft' => 'layers',
            'correct_score' => 'percent',
            'corners_over_under' => 'crosshair',
            'cards_over_under' => 'shield-alert',
        ];
    }

    public static function icon(string $code): string
    {
        return self::iconMap()[$code] ?? 'sparkles';
    }

    /**
     * @return array<int, string>
     */
    public static function categories(): array
    {
        return [
            'result' => 'Match outcome',
            'goals' => 'Goals',
            'halftime' => 'Half-time',
            'score' => 'Scoreline',
            'corners' => 'Corners',
            'cards' => 'Cards',
        ];
    }
}
