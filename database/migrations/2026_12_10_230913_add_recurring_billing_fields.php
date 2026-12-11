<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->json('gateway_price_ids')->nullable()->after('provider_price_id');
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->string('provider_subscription_id')->nullable()->after('provider_reference')->index();
            $table->string('gateway_customer_id')->nullable()->after('provider_subscription_id');
            $table->boolean('auto_renew')->default(false)->after('gateway_customer_id');
            $table->boolean('cancel_at_period_end')->default(false)->after('auto_renew');
        });

        Schema::table('payment_checkouts', function (Blueprint $table): void {
            $table->foreignId('subscription_id')->nullable()->after('plan_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payment_checkouts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('subscription_id');
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropColumn(['provider_subscription_id', 'gateway_customer_id', 'auto_renew', 'cancel_at_period_end']);
        });

        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn('gateway_price_ids');
        });
    }
};
