<?php

namespace App\Services\Billing;

use App\Models\PaymentCheckout;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class BachsGateway implements PaymentGateway
{
    public function __construct(
        private readonly ?string $secretKey = null,
        private readonly string $baseUrl = 'https://api.bachs.io',
    ) {}

    public function name(): string
    {
        return 'bachs';
    }

    public function isConfigured(): bool
    {
        return filled($this->secretKey);
    }

    public function initialize(
        User $user,
        Plan $plan,
        string $reference,
        string $successUrl,
        string $cancelUrl,
    ): PaymentSession {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Bachs is not configured yet.');
        }

        $response = $this->client()->post('/v1/checkout-sessions', [
            'pricing' => [
                'currency' => (string) $plan->currency,
                'amount' => number_format((float) $plan->price, 2, '.', ''),
            ],
            'customer' => [
                'email' => $user->email,
                'name' => $user->name,
            ],
            'reference' => $reference,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'metadata' => [
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'plan' => $plan->slug,
            ],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException($this->errorMessage($response->json(), 'Could not start the Bachs payment.'));
        }

        $data = (array) $response->json();
        $checkoutId = (string) ($data['checkout_id'] ?? '');
        $checkoutUrl = (string) ($data['checkout_url'] ?? '');

        if ($checkoutId === '' || $checkoutUrl === '') {
            throw new RuntimeException('Bachs did not return a checkout URL.');
        }

        return new PaymentSession(
            gateway: $this->name(),
            reference: $reference,
            externalId: $checkoutId,
            authorizationUrl: $checkoutUrl,
            amount: (string) $plan->price,
            currency: (string) $plan->currency,
            meta: ['checkout_id' => $checkoutId],
        );
    }

    public function verify(PaymentCheckout $checkout): PaymentResult
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Bachs is not configured yet.');
        }

        if (blank($checkout->external_id)) {
            return PaymentResult::failure(
                'failed',
                (string) $checkout->amount,
                (string) $checkout->currency,
                'This Bachs checkout has no session reference.',
            );
        }

        $response = $this->client()->get('/v1/checkout-sessions/'.rawurlencode((string) $checkout->external_id));

        if (! $response->successful()) {
            throw new RuntimeException($this->errorMessage($response->json(), 'Could not verify the Bachs payment.'));
        }

        $data = (array) $response->json();
        $status = strtolower((string) ($data['status'] ?? 'open'));
        $paymentStatus = strtolower((string) ($data['payment_status'] ?? ''));
        $chargeStatus = strtolower((string) data_get($data, 'charge.status', ''));
        $amount = (string) ($data['amount'] ?? $checkout->amount);
        $currency = (string) ($data['currency'] ?? $checkout->currency);
        $externalId = (string) ($data['checkout_id'] ?? $checkout->external_id);

        $succeeded = ($status === 'completed'
            && in_array($paymentStatus, ['succeeded', 'success'], true))
            || $chargeStatus === 'succeeded';

        if ($succeeded) {
            return PaymentResult::success($amount, $currency, 'Payment confirmed by Bachs.', $externalId, [
                'gateway' => $this->name(),
                'status' => $status,
                'payment_status' => $paymentStatus,
            ]);
        }

        $message = match (true) {
            in_array($status, ['cancelled', 'canceled'], true) => 'The Bachs checkout was cancelled.',
            $status === 'expired' => 'The Bachs checkout expired before payment.',
            $status === 'completed' => (string) (data_get($data, 'charge.failure_message') ?? 'The Bachs payment did not succeed.'),
            default => 'The Bachs payment has not been completed yet.',
        };

        return PaymentResult::failure(
            $status === 'open' ? 'pending' : ($paymentStatus !== '' ? $paymentStatus : $status),
            $amount,
            $currency,
            $message,
            $externalId,
            ['gateway' => $this->name(), 'status' => $status],
        );
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withToken((string) $this->secretKey)
            ->acceptJson()
            ->timeout(20);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function errorMessage(array $body, string $fallback): string
    {
        return (string) ($body['detail'] ?? $body['message'] ?? $fallback);
    }
}
