<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $markets = [
            ['total_rounds', 'Total Rounds', 'totals', 'Over/under the scheduled fight round total.', 70],
            ['fight_goes_distance', 'Will the Fight Go the Distance', 'fight', 'Whether the fight reaches the final bell.', 71],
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
            'total_rounds',
            'fight_goes_distance',
        ])->delete();
    }
};
