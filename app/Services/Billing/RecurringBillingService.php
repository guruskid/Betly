<?php

namespace App\Services\Billing;

use App\Models\PaymentCheckout;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class RecurringBillingService
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly BachsGateway $bachs,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handlePaystackEvent(string $event, array $data): void
    {
        match ($event) {
            'subscription.create' => $this->paystackSubscriptionCreated($data),
            'charge.success' => $this->paystackChargeSucceeded($data),
            'subscription.not_renew', 'subscription.disable' => $this->paystackSubscriptionStopped($data),
            'invoice.payment_failed' => $this->paystackPaymentFailed($data),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handleBachsEvent(string $event, array $payload): void
    {
        $data = (array) ($payload['data'] ?? []);

        match ($event) {
            'customer.subscription.created', 'customer.subscription.updated',
            'customer.subscription.deleted' => $this->syncBachsSubscription(
                (string) ($data['id'] ?? ''),
                $event,
            ),
            'invoice.paid' => $this->bachsInvoicePaid($data),
            'invoice.payment_failed' => $this->bachsPaymentFailed($data),
            default => null,
        };
    }

    /**
     * Re-read a Bachs subscription from the API. Unsigned webhook payloads are
     * only used to identify the subscription; all state comes from Bachs.
     */
    public function syncBachsSubscription(string $subscriptionId, string $event = 'customer.subscription.updated'): ?Subscription
    {
        if ($subscriptionId === '') {
            return null;
        }

        $local = Subscription::query()
            ->where('provider_subscription_id', $subscriptionId)
            ->latest('id')
            ->first();

        $data = $this->bachs->fetchSubscription($subscriptionId);

        if ($data === null) {
            if ($local && $event === 'customer.subscription.deleted') {
                $this->subscriptions->cancel($local);
            }

            return $local;
        }

        $this->bachsSubscriptionChanged($data);

        return Subscription::query()
            ->where('provider_subscription_id', $subscriptionId)
            ->latest('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function paystackSubscriptionCreated(array $data): void
    {
        $planCode = (string) data_get($data, 'plan.plan_code', '');
        $plan = $this->planByGatewayCode('paystack', $planCode);

        if (! $plan) {
            Log::warning('Paystack subscription for an unknown plan', ['plan_code' => $planCode]);

            return;
        }

        $user = $this->userFromProvider($data);

        if (! $user) {
            Log::warning('Paystack subscription for an unknown customer', ['email' => data_get($data, 'customer.email')]);

            return;
        }

        if ($this->hasConflictingActivePlan($user, $plan)) {
            Log::warning('Ignored Paystack subscription event for a plan that is no longer active', [
                'user_id' => $user->id,
                'plan' => $plan->slug,
            ]);

            return;
        }

        $subscriptionCode = (string) (data_get($data, 'subscription_code') ?? data_get($data, 'code') ?? '');

        if ($subscriptionCode === '') {
            return;
        }

        $periodEnd = $this->date(data_get($data, 'next_payment_date'));

        $subscription = $this->subscriptions->renew(
            $user,
            $plan,
            'paystack',
            $subscriptionCode,
            $subscriptionCode,
            $periodEnd,
            [
                'gateway_status' => (string) data_get($data, 'status', 'active'),
                'gateway_customer_id' => data_get($data, 'customer.customer_code'),
            ],
        );

        $this->subscriptions->applyProviderDetails($subscription, [
            'gateway_customer_id' => data_get($data, 'customer.customer_code'),
            'cancel_at_period_end' => (bool) data_get($data, 'cancel_at_period_end', false),
        ]);

        if (is_string(data_get($data, 'email_token')) && data_get($data, 'email_token') !== '') {
            $this->subscriptions->mergeMeta($subscription, ['email_token' => data_get($data, 'email_token')]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function paystackChargeSucceeded(array $data): void
    {
        $reference = (string) (data_get($data, 'reference') ?? '');

        if ($reference === '') {
            return;
        }

        if (PaymentCheckout::query()->where('reference', $reference)->exists()) {
            return;
        }

        $planCode = (string) data_get($data, 'plan.plan_code', '');
        $plan = $this->planByGatewayCode('paystack', $planCode);

        if (! $plan) {
            return;
        }

        $user = $this->userFromProvider($data);

        if (! $user) {
            return;
        }

        if ($this->hasConflictingActivePlan($user, $plan)) {
            Log::warning('Ignored Paystack renewal for a plan that is no longer active', [
                'user_id' => $user->id,
                'reference' => $reference,
            ]);

            return;
        }

        $subscriptionCode = data_get($data, 'subscription.subscription_code')
            ?? data_get($data, 'subscription_code');
        $subscriptionCode = is_string($subscriptionCode) && $subscriptionCode !== '' ? $subscriptionCode : null;
        $periodEnd = $this->date(data_get($data, 'subscription.next_payment_date'));

        $subscription = $this->subscriptions->renew(
            $user,
            $plan,
            'paystack',
            $reference,
            $subscriptionCode,
            $periodEnd,
            [
                'gateway_status' => 'success',
                'renewal' => true,
                'gateway_customer_id' => data_get($data, 'customer.customer_code'),
            ],
        );

        if (is_string(data_get($data, 'email_token')) && data_get($data, 'email_token') !== '') {
            $this->subscriptions->mergeMeta($subscription, ['email_token' => data_get($data, 'email_token')]);
        }

        $amount = is_numeric($data['amount'] ?? null)
            ? number_format(((int) $data['amount']) / 100, 2, '.', '')
            : (string) $plan->price;

        $this->recordPayment($user, $plan, $subscription, 'paystack', $reference, $amount, (string) ($data['currency'] ?? $plan->currency), [
            'provider_reference' => $reference,
            'external_id' => isset($data['id']) ? (string) $data['id'] : null,
            'renewal' => true,
            'channel' => $data['channel'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function paystackSubscriptionStopped(array $data): void
    {
        $subscriptionCode = (string) (data_get($data, 'subscription_code') ?? data_get($data, 'code') ?? '');

        if ($subscriptionCode === '') {
            return;
        }

        $subscription = Subscription::query()
            ->where('provider_subscription_id', $subscriptionCode)
            ->first();

        if ($subscription) {
            $this->subscriptions->scheduleCancellation($subscription);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function paystackPaymentFailed(array $data): void
    {
        $subscriptionCode = (string) (data_get($data, 'subscription.subscription_code')
            ?? data_get($data, 'subscription_code')
            ?? '');

        if ($subscriptionCode === '') {
            return;
        }

        $subscription = Subscription::query()
            ->where('provider_subscription_id', $subscriptionCode)
            ->first();

        if ($subscription) {
            $this->subscriptions->markPaymentFailed($subscription, 'Paystack could not charge the saved card.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function bachsSubscriptionChanged(array $data): void
    {
        $status = strtolower((string) ($data['status'] ?? ''));
        $subscriptionId = (string) ($data['id'] ?? '');

        if ($subscriptionId === '') {
            return;
        }

        if (in_array($status, ['canceled', 'unpaid'], true)) {
            $subscription = Subscription::query()
                ->where('provider_subscription_id', $subscriptionId)
                ->first();

            if ($subscription) {
                if ($status === 'canceled') {
                    $this->subscriptions->cancel($subscription);
                } else {
                    $subscription->update([
                        'status' => 'unpaid',
                        'meta' => array_merge($subscription->meta ?? [], [
                            'payment_status' => 'unpaid',
                            'payment_failed_at' => now()->toIso8601String(),
                        ]),
                    ]);
                }
            }

            return;
        }

        $plan = $this->planByGatewayCode('bachs', (string) (data_get($data, 'product.id') ?? ''));

        if (! $plan) {
            Log::warning('Bachs subscription for an unknown product', ['product' => data_get($data, 'product.id')]);

            return;
        }

        $user = $this->userFromProvider($data);

        if (! $user) {
            Log::warning('Bachs subscription for an unknown customer', ['email' => data_get($data, 'customer.email')]);

            return;
        }

        if ($this->hasConflictingActivePlan($user, $plan)) {
            Log::warning('Ignored Bachs subscription event for a plan that is no longer active', [
                'user_id' => $user->id,
                'subscription_id' => $subscriptionId,
            ]);

            return;
        }

        $periodEnd = $this->date($data['current_period_end'] ?? null);

        $subscription = $this->subscriptions->renew(
            $user,
            $plan,
            'bachs',
            $subscriptionId,
            $subscriptionId,
            $periodEnd,
            [
                'gateway_status' => $status,
                'gateway_customer_id' => data_get($data, 'customer.customer_id'),
            ],
        );

        $this->subscriptions->applyProviderDetails($subscription, [
            'gateway_customer_id' => data_get($data, 'customer.customer_id'),
            'cancel_at_period_end' => (bool) ($data['cancel_at_period_end'] ?? false),
        ]);

        if ($status === 'past_due') {
            $this->subscriptions->markPaymentFailed($subscription, 'Bachs is retrying the renewal payment.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function bachsInvoicePaid(array $data): void
    {
        $subscriptionId = (string) (data_get($data, 'subscription_id')
            ?? data_get($data, 'subscription.id')
            ?? '');

        if ($subscriptionId === '') {
            return;
        }

        $subscription = $this->syncBachsSubscription($subscriptionId, 'invoice.paid');

        if (! $subscription || ! $subscription->plan || ! $subscription->user || ! $subscription->isActive()) {
            return;
        }

        $periodEnd = $subscription->ends_at;
        $reference = 'BACHS-RENEW-'.$subscription->id.'-'.($periodEnd?->timestamp ?? now()->timestamp);

        $this->recordPayment(
            $subscription->user,
            $subscription->plan,
            $subscription,
            'bachs',
            $reference,
            (string) $subscription->plan->price,
            (string) $subscription->plan->currency,
            [
                'provider_reference' => $subscriptionId,
                'renewal' => true,
                'verified_from_api' => true,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function bachsPaymentFailed(array $data): void
    {
        $subscriptionId = (string) (data_get($data, 'subscription_id')
            ?? data_get($data, 'subscription.id')
            ?? '');

        if ($subscriptionId === '') {
            return;
        }

        $subscription = $this->syncBachsSubscription($subscriptionId, 'invoice.payment_failed');

        if ($subscription && $subscription->status === 'active') {
            $this->subscriptions->markPaymentFailed($subscription, 'Bachs could not charge the saved card.');
        }
    }

    private function planByGatewayCode(string $gateway, string $code): ?Plan
    {
        if ($code === '') {
            return null;
        }

        return Plan::query()
            ->whereNotNull('gateway_price_ids')
            ->get()
            ->first(fn (Plan $plan): bool => $plan->gatewayPriceId($gateway) === $code);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function hasConflictingActivePlan(User $user, Plan $plan): bool
    {
        return Subscription::query()
            ->active()
            ->where('user_id', $user->id)
            ->where('plan_id', '!=', $plan->id)
            ->exists();
    }

    private function userFromProvider(array $data): ?User
    {
        $userId = data_get($data, 'metadata.user_id');

        if (is_numeric($userId)) {
            $user = User::query()->find((int) $userId);

            if ($user) {
                return $user;
            }
        }

        $email = data_get($data, 'customer.email') ?? data_get($data, 'customer_email');

        if (! is_string($email) || $email === '') {
            return null;
        }

        return User::query()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
            ->first();
    }

    private function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function recordPayment(
        User $user,
        Plan $plan,
        Subscription $subscription,
        string $gateway,
        string $reference,
        string $amount,
        string $currency,
        array $meta,
    ): void {
        PaymentCheckout::query()->firstOrCreate(
            ['reference' => $reference],
            [
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'subscription_id' => $subscription->id,
                'gateway' => $gateway,
                'external_id' => $meta['external_id'] ?? null,
                'authorization_url' => '',
                'amount' => $amount,
                'currency' => strtoupper($currency),
                'status' => 'completed',
                'completed_at' => now(),
                'meta' => $meta,
            ],
        );
    }
}
