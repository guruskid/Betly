<?php

namespace App\Services\Billing;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Carbon;

class SubscriptionService
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function activate(User $user, Plan $plan, string $provider = 'manual', ?string $reference = null, array $meta = []): Subscription
    {
        Subscription::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->update(['status' => 'cancelled', 'cancelled_at' => now()]);

        $startsAt = now();
        $endsAt = match ($plan->billing_period) {
            'weekly' => Carbon::parse($startsAt)->addWeek(),
            'monthly' => Carbon::parse($startsAt)->addMonth(),
            'yearly' => Carbon::parse($startsAt)->addYear(),
            default => null,
        };

        return Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'provider' => $provider,
            'provider_reference' => $reference,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'meta' => $meta,
        ]);
    }

    public function cancel(Subscription $subscription): void
    {
        $subscription->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
        ]);
    }
}
