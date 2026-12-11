<?php

namespace App\Console\Commands;

use App\Models\Plan;
use App\Services\Billing\BachsGateway;
use App\Services\Billing\PaystackService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('betly:sync-payment-plans')]
#[Description('Create recurring Paystack plans and Bachs products for paid local plans.')]
class SyncPaymentPlans extends Command
{
    public function handle(PaystackService $paystack, BachsGateway $bachs): int
    {
        $plans = Plan::query()
            ->where('is_active', true)
            ->where('price', '>', 0)
            ->whereIn('billing_period', ['weekly', 'monthly', 'yearly'])
            ->orderBy('sort_order')
            ->get();

        if ($plans->isEmpty()) {
            $this->info('No recurring paid plans to sync.');

            return self::SUCCESS;
        }

        $created = 0;
        $skipped = 0;

        foreach ($plans as $plan) {
            if ($paystack->isConfigured() && $plan->gatewayPriceId('paystack') === null) {
                try {
                    $plan->setGatewayPriceId('paystack', $paystack->createPlan($plan));
                    $plan->save();
                    $created++;
                    $this->info("Paystack plan created for {$plan->name} ({$plan->slug}).");
                } catch (Throwable $exception) {
                    report($exception);
                    $this->warn("Paystack plan failed for {$plan->name}: {$exception->getMessage()}");
                }
            } else {
                $skipped++;
            }

            if ($bachs->isConfigured() && strtoupper((string) $plan->currency) === 'USD' && $plan->gatewayPriceId('bachs') === null) {
                try {
                    $plan->setGatewayPriceId('bachs', $bachs->createProduct($plan));
                    $plan->save();
                    $created++;
                    $this->info("Bachs product created for {$plan->name} ({$plan->slug}).");
                } catch (Throwable $exception) {
                    report($exception);
                    $this->warn("Bachs product failed for {$plan->name}: {$exception->getMessage()}");
                }
            }
        }

        $this->info("Recurring billing sync complete: {$created} created, {$skipped} already had Paystack codes or were skipped.");

        return self::SUCCESS;
    }
}
