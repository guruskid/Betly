<?php

namespace App\Services\Billing;

use App\Models\PaymentCheckout;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PaystackService implements PaymentGateway
{
    public function __construct(
        private readonly ?string $secretKey = null,
        private readonly string $baseUrl = 'https://api.paystack.co',
    ) {}

    public function name(): string
    {
        return 'paystack';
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
            throw new RuntimeException('Paystack is not configured yet.');
        }

        $amount = $this->minorUnits((string) $plan->price);

        $response = $this->client()->post('/transaction/initialize', [
            'email' => $user->email,
            'amount' => $amount,
            'currency' => $plan->currency,
            'reference' => $reference,
            'callback_url' => $successUrl,
            'metadata' => [
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'plan' => $plan->slug,
                'cancel_url' => $cancelUrl,
            ],
        ]);

        if (! $response->successful() || ! $response->json('status')) {
            throw new RuntimeException($response->json('message') ?? 'Could not start the Paystack payment.');
        }

        $data = $response->json('data', []);

        return new PaymentSession(
            gateway: $this->name(),
            reference: $reference,
            externalId: isset($data['access_code']) ? (string) $data['access_code'] : null,
            authorizationUrl: (string) ($data['authorization_url'] ?? ''),
            amount: (string) $plan->price,
            currency: (string) $plan->currency,
            meta: ['payment_reference' => (string) ($data['reference'] ?? $reference)],
        );
    }

    public function verify(PaymentCheckout $checkout): PaymentResult
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Paystack is not configured yet.');
        }

        $response = $this->client()->get('/transaction/verify/'.rawurlencode($checkout->reference));

        if (! $response->successful() || ! $response->json('status')) {
            throw new RuntimeException($response->json('message') ?? 'Could not verify the Paystack payment.');
        }

        $data = (array) $response->json('data', []);
        $status = (string) ($data['status'] ?? 'failed');
        $amount = $this->decimalAmount($data['amount'] ?? 0);
        $currency = (string) ($data['currency'] ?? $checkout->currency);
        $externalId = isset($data['id']) ? (string) $data['id'] : $checkout->externalId;

        if ($status !== 'success') {
            $message = (string) ($data['gateway_response'] ?? 'The Paystack payment was not successful.');

            return PaymentResult::failure($status, $amount, $currency, $message, $externalId, [
                'gateway' => $this->name(),
                'reference' => (string) ($data['reference'] ?? $checkout->reference),
            ]);
        }

        return PaymentResult::success(
            $amount,
            $currency,
            'Payment confirmed by Paystack.',
            $externalId,
            [
                'gateway' => $this->name(),
                'reference' => (string) ($data['reference'] ?? $checkout->reference),
                'channel' => $data['channel'] ?? null,
            ],
        );
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withToken((string) $this->secretKey)
            ->acceptJson()
            ->timeout(20);
    }

    private function minorUnits(string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function decimalAmount(mixed $amount): string
    {
        return number_format(((int) $amount) / 100, 2, '.', '');
    }
}
