<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('prediction_markets')->updateOrInsert(
            ['code' => 'first_leg_checkout_total'],
            [
                'name' => '1st Leg Checkout Total',
                'category' => 'legs',
                'description' => 'Winning checkout score in the first leg of a darts match.',
                'is_active' => true,
                'supports_direct_booking' => false,
                'sort_order' => 58,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    public function down(): void
    {
        DB::table('prediction_markets')->where('code', 'first_leg_checkout_total')->delete();
    }
};
