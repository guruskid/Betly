<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $markets = [
            ['home_or_over_2_5', 'Home or Over 2.5', 'goals', 'Home win or three or more total goals.', 45],
            ['draw_or_over_2_5', 'Draw or Over 2.5', 'goals', 'Draw or three or more total goals.', 46],
            ['away_or_over_2_5', 'Away or Over 2.5', 'goals', 'Away win or three or more total goals.', 47],
            ['double_chance_under_4_5', 'Double Chance & Under 4.5', 'result', 'Double chance outcome combined with under 4.5 total goals.', 48],
            ['double_chance_over_4_5', 'Double Chance & Over 4.5', 'result', 'Double chance outcome combined with over 4.5 total goals.', 49],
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
            'home_or_over_2_5',
            'draw_or_over_2_5',
            'away_or_over_2_5',
            'double_chance_under_4_5',
            'double_chance_over_4_5',
        ])->delete();
    }
};
