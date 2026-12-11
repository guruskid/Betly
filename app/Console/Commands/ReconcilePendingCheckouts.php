<?php

namespace App\Console\Commands;

use App\Models\PaymentCheckout;
use App\Services\Billing\BillingService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('betly:reconcile-payments {--minutes=15} {--limit=50}')]
#[Description('Re-verify pending payment checkouts in case a gateway callback or webhook was missed.')]
class ReconcilePendingCheckouts extends Command
{
    public function handle(BillingService $billing): int
    {
        $minutes = max(5, (int) $this->option('minutes'));
        $limit = max(1, min(200, (int) $this->option('limit')));

        $checkouts = PaymentCheckout::query()
            ->with('plan')
            ->where('status', 'pending')
            ->where('created_at', '<=', now()->subMinutes($minutes))
            ->where('created_at', '>=', now()->subDay())
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $confirmed = 0;
        $stillPending = 0;
        $failed = 0;

        foreach ($checkouts as $checkout) {
            try {
                $result = $billing->verify($checkout);
            } catch (Throwable $exception) {
                report($exception);
                $this->warn("Could not verify {$checkout->reference}: {$exception->getMessage()}");

                continue;
            }

            if ($result->successful) {
                $confirmed++;
                $this->info("Confirmed {$checkout->reference} for user {$checkout->user_id}.");

                continue;
            }

            $result->isPending() ? $stillPending++ : $failed++;
        }

        $this->info("Reconciled {$checkouts->count()} checkout(s): {$confirmed} confirmed, {$stillPending} still pending, {$failed} closed.");

        return self::SUCCESS;
    }
}
