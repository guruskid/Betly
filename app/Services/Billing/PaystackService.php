<?php

namespace App\Services\Billing;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class PaystackService
{
    public function __construct(
        private readonly ?string $secretKey = null,
        private readonly string $baseUrl = 'https://api.paystack.co',
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->secretKey);
    }

    /**
     * @return array{authorization_url: string, access_code: string, reference: string}
     */
    public function initialize(User $user, Plan $plan): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Card checkout is not configured yet.');
        }

        $reference = 'PREDIT-'.Str::upper(Str::random(16));

        $response = $this->client()->post('/transaction/initialize', [
            'email' => $user->email,
            'amount' => (int) round((float) $plan->price * 100),
            'currency' => $plan->currency,
            'reference' => $reference,
            'callback_url' => route('billing.callback'),
            'metadata' => [
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'plan' => $plan->slug,
            ],
        ]);

        if (! $response->successful() || ! $response->json('status')) {
            throw new RuntimeException($response->json('message') ?? 'Could not start payment.');
        }

        $data = $response->json('data', []);

        return [
            'authorization_url' => (string) ($data['authorization_url'] ?? ''),
            'access_code' => (string) ($data['access_code'] ?? ''),
            'reference' => (string) ($data['reference'] ?? $reference),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function verify(string $reference): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Card checkout is not configured yet.');
        }

        $response = $this->client()->get('/transaction/verify/'.rawurlencode($reference));

        if (! $response->successful() || ! $response->json('status')) {
            throw new RuntimeException($response->json('message') ?? 'Could not verify payment.');
        }

        return (array) $response->json('data', []);
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withToken((string) $this->secretKey)
            ->acceptJson()
            ->timeout(20);
    }
}
