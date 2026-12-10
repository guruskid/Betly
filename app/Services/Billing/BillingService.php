<?php

namespace App\Services\Billing;

use App\Models\PaymentCheckout;
use App\Models\Plan;
use App\Models\User;
use App\Services\IdempotencyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class BillingService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly SubscriptionService $subscriptions,
        private readonly IdempotencyService $idempotency,
    ) {}

    public function start(User $user, Plan $plan, string $successUrl, string $cancelUrl): PaymentCheckout
    {
        if ($plan->isFree()) {
            throw new RuntimeException('The Free plan does not need a payment.');
        }

        $gateways = $this->gateways->available();

        if ($gateways === []) {
            throw new RuntimeException('No payment gateway is configured. Add Paystack or Bachs keys to enable card checkout.');
        }

        shuffle($gateways);

        $lastException = null;

        foreach ($gateways as $gateway) {
            $reference = 'PREDIT-'.Str::upper(Str::random(24));

            try {
                $session = $gateway->initialize($user, $plan, $reference, $successUrl, $cancelUrl);

                return PaymentCheckout::create([
                    'user_id' => $user->id,
                    'plan_id' => $plan->id,
                    'gateway' => $session->gateway,
                    'reference' => $session->reference,
                    'external_id' => $session->externalId,
                    'authorization_url' => $session->authorizationUrl,
                    'amount' => $plan->price,
                    'currency' => $plan->currency,
                    'status' => 'pending',
                    'meta' => $session->meta,
                ]);
            } catch (Throwable $exception) {
                report($exception);
                $lastException = $exception;
            }
        }

        throw new RuntimeException($lastException?->getMessage() ?? 'Could not start a payment. Please try again.');
    }

    public function findForUser(User $user, string $reference): ?PaymentCheckout
    {
        return PaymentCheckout::query()
            ->with('plan')
            ->where('user_id', $user->id)
            ->where('reference', $reference)
            ->first();
    }

    public function findByExternalId(string $externalId): ?PaymentCheckout
    {
        return PaymentCheckout::query()
            ->with('plan')
            ->where('external_id', $externalId)
            ->first();
    }

    public function verify(PaymentCheckout $checkout): PaymentResult
    {
        $checkout->loadMissing('plan');

        if ($checkout->status === 'completed') {
            return PaymentResult::success(
                (string) $checkout->amount,
                (string) $checkout->currency,
                'This payment has already been confirmed.',
            );
        }

        if (! $checkout->plan) {
            return PaymentResult::failure(
                'failed',
                (string) $checkout->amount,
                (string) $checkout->currency,
                'The plan for this payment is no longer available.',
            );
        }

        $gateway = $this->gateways->find($checkout->gateway);
        $result = $gateway->verify($checkout);

        if (! $result->successful) {
            $this->recordAttempt($checkout, $result);

            return $result;
        }

        if (! $this->amountMatches($checkout, $result)) {
            $failure = PaymentResult::failure(
                'failed',
                $result->amount,
                $result->currency,
                'The amount or currency returned by the payment gateway did not match this plan.',
                $result->externalId,
            );

            $this->recordAttempt($checkout, $failure);

            return $failure;
        }

        DB::transaction(function () use ($checkout, $result): void {
            $this->idempotency->execute(
                'billing:checkout',
                $checkout->reference,
                [
                    'user_id' => $checkout->user_id,
                    'plan_id' => $checkout->plan_id,
                    'gateway' => $checkout->gateway,
                    'amount' => $result->amount,
                ],
                fn (): int => $this->subscriptions->activate(
                    $checkout->user,
                    $checkout->plan,
                    $checkout->gateway,
                    $checkout->reference,
                    array_merge($checkout->meta ?? [], [
                        'payment_reference' => $checkout->reference,
                        'payment_gateway' => $checkout->gateway,
                        'amount' => (float) $result->amount,
                        'currency' => $result->currency,
                        'gateway_status' => $result->status,
                    ]),
                )->id,
            );

            $checkout->update([
                'status' => 'completed',
                'completed_at' => now(),
                'meta' => array_merge($checkout->meta ?? [], [
                    'gateway_reference' => $result->externalId,
                    'gateway_status' => $result->status,
                ]),
            ]);
        });

        return PaymentResult::success(
            $result->amount,
            $result->currency,
            "Payment confirmed. Your {$checkout->plan->name} plan is active.",
            $result->externalId,
            $result->meta,
        );
    }

    private function recordAttempt(PaymentCheckout $checkout, PaymentResult $result): void
    {
        $status = $result->isPending()
            ? 'pending'
            : (in_array($result->status, ['cancelled', 'canceled', 'expired'], true) ? 'cancelled' : 'failed');

        $checkout->update([
            'status' => $status,
            'meta' => array_merge($checkout->meta ?? [], [
                'last_attempt_status' => $result->status,
                'last_attempt_message' => $result->message,
                'last_attempted_at' => now()->toIso8601String(),
            ]),
        ]);
    }

    private function amountMatches(PaymentCheckout $checkout, PaymentResult $result): bool
    {
        return strtoupper($checkout->currency) === strtoupper($result->currency)
            && $this->minorUnits((string) $checkout->amount) === $this->minorUnits($result->amount);
    }

    private function minorUnits(string $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
