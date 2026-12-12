<?php

namespace App\Services\Billing;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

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
            ->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'auto_renew' => false,
                'cancel_at_period_end' => false,
            ]);

        $startsAt = now();

        return Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'provider' => $provider,
            'provider_reference' => $reference,
            'starts_at' => $startsAt,
            'ends_at' => $this->periodEnd($plan, $startsAt),
            'meta' => $meta,
        ]);
    }

    /**
     * Extend or create the subscription from a verified provider renewal.
     *
     * @param  array<string, mixed>  $meta
     */
    public function renew(
        User $user,
        Plan $plan,
        string $provider,
        string $reference,
        ?string $providerSubscriptionId = null,
        ?Carbon $periodEnd = null,
        array $meta = [],
    ): Subscription {
        $subscription = Subscription::query()
            ->where('user_id', $user->id)
            ->where('plan_id', $plan->id)
            ->where('provider', $provider)
            ->latest('id')
            ->first();

        if ($subscription === null) {
            $subscription = $this->activate($user, $plan, $provider, $reference, $meta);
        } else {
            $subscription->update([
                'status' => 'active',
                'provider_reference' => $reference,
                'ends_at' => $periodEnd ?? $this->periodEnd($plan),
                'cancelled_at' => null,
                'cancel_at_period_end' => false,
                'meta' => array_merge($subscription->meta ?? [], $meta),
            ]);
        }

        $this->applyProviderDetails($subscription, array_merge($meta, [
            'provider_subscription_id' => $providerSubscriptionId,
            'current_period_end' => $periodEnd?->toIso8601String(),
            'auto_renew' => true,
        ]));

        return $subscription->refresh();
    }

    /**
     * Save provider identifiers without changing the local plan period.
     *
     * @param  array<string, mixed>  $meta
     */
    public function applyProviderDetails(Subscription $subscription, array $meta): void
    {
        $attributes = [];

        if (array_key_exists('provider_subscription_id', $meta) && is_string($meta['provider_subscription_id']) && $meta['provider_subscription_id'] !== '') {
            $attributes['provider_subscription_id'] = $meta['provider_subscription_id'];
        }

        if (array_key_exists('gateway_customer_id', $meta) && is_string($meta['gateway_customer_id']) && $meta['gateway_customer_id'] !== '') {
            $attributes['gateway_customer_id'] = $meta['gateway_customer_id'];
        }

        if (array_key_exists('current_period_end', $meta) && is_string($meta['current_period_end']) && $meta['current_period_end'] !== '') {
            $attributes['ends_at'] = Carbon::parse($meta['current_period_end']);
        }

        if (array_key_exists('auto_renew', $meta)) {
            $attributes['auto_renew'] = (bool) $meta['auto_renew'];
        }

        if (array_key_exists('cancel_at_period_end', $meta)) {
            $attributes['cancel_at_period_end'] = (bool) $meta['cancel_at_period_end'];
        }

        if ($attributes !== []) {
            $subscription->forceFill($attributes)->save();
        }
    }

    public function activeForUser(User $user): ?Subscription
    {
        return Subscription::query()
            ->active()
            ->with('plan')
            ->where('user_id', $user->id)
            ->latest('starts_at')
            ->first();
    }

    /**
     * @return Collection<int, Subscription>
     */
    public function activeSubscriptionsFor(User $user): Collection
    {
        return Subscription::query()
            ->active()
            ->with('plan')
            ->where('user_id', $user->id)
            ->get();
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function mergeMeta(Subscription $subscription, array $meta): void
    {
        $subscription->update([
            'meta' => array_merge($subscription->meta ?? [], $meta),
        ]);
    }

    public function scheduleCancellation(Subscription $subscription): void
    {
        $subscription->update(['cancel_at_period_end' => true]);
    }

    public function markPaymentFailed(Subscription $subscription, ?string $message = null): void
    {
        $subscription->update([
            'meta' => array_merge($subscription->meta ?? [], [
                'payment_status' => 'past_due',
                'payment_failed_at' => now()->toIso8601String(),
                'payment_failure_message' => $message,
            ]),
        ]);
    }

    public function markPaymentRecovered(Subscription $subscription): void
    {
        $subscription->update([
            'status' => 'active',
            'meta' => array_merge($subscription->meta ?? [], [
                'payment_status' => 'ok',
                'payment_recovered_at' => now()->toIso8601String(),
            ]),
        ]);
    }

    public function cancel(Subscription $subscription): void
    {
        $subscription->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'auto_renew' => false,
        ]);
    }

    public function periodEnd(Plan $plan, ?Carbon $from = null): ?Carbon
    {
        $start = $from ? $from->copy() : now();

        return match ($plan->billing_period) {
            'weekly' => $start->addWeek(),
            'monthly' => $start->addMonth(),
            'yearly' => $start->addYear(),
            default => null,
        };
    }
}
