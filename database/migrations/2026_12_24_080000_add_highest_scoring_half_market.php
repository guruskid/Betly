<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('prediction_markets')->updateOrInsert(
            ['code' => 'highest_scoring_half'],
            [
                'name' => 'Highest Scoring Half',
                'category' => 'halftime',
                'description' => 'Whether the first half, second half or neither scores more goals.',
                'is_active' => true,
                'supports_direct_booking' => true,
                'sort_order' => 43,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    public function down(): void
    {
        DB::table('prediction_markets')->where('code', 'highest_scoring_half')->delete();
    }
};
