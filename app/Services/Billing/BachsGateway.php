<?php

namespace App\Services\Billing;

use App\Models\PaymentCheckout;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class BachsGateway implements PaymentGateway, SubscriptionCancellationGateway
{
    public function __construct(
        private readonly ?string $secretKey = null,
        private readonly string $baseUrl = 'https://api.bachs.io',
        private readonly ?string $sandboxEmail = null,
    ) {}

    public function name(): string
    {
        return 'bachs';
    }

    public function isConfigured(): bool
    {
        return GatewayCredentials::usable($this->secretKey);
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

        $metadata = [
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'plan' => $plan->slug,
            'reference' => $reference,
        ];
        $priceId = $plan->gatewayPriceId($this->name());
        $customerEmail = $this->customerEmail($user);

        $payload = strtoupper((string) $plan->currency) === 'USD' && $priceId !== null
            ? [
                'product_cart' => [['product_id' => $priceId, 'quantity' => 1]],
                'customer' => ['email' => $customerEmail, 'name' => $user->name],
                'billing_currency' => (string) $plan->currency,
                'metadata' => $metadata,
            ]
            : [
                'pricing' => [
                    'currency' => (string) $plan->currency,
                    'amount' => number_format((float) $plan->price, 2, '.', ''),
                ],
                'customer' => [
                    'email' => $customerEmail,
                    'name' => $user->name,
                ],
                'reference' => $reference,
                'metadata' => $metadata,
            ];

        // Carry our reference through the redirect so the callback can find
        // the checkout even when Bachs does not append its own parameters.
        $successUrl = $this->withQuery($successUrl, ['reference' => $reference]);

        // Bachs rejects loopback/private success and cancel URLs. Locally we
        // omit them and rely on the webhook or payment reconciliation to
        // confirm the checkout after the customer closes the hosted page.
        if ($this->isPublicUrl($successUrl)) {
            $payload['success_url'] = $successUrl;
        }

        if ($this->isPublicUrl($cancelUrl)) {
            $payload['cancel_url'] = $cancelUrl;
        }

        $response = $this->client()->post('/v1/checkout-sessions', $payload);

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
            $subscriptionId = data_get($data, 'subscription_id')
                ?? data_get($data, 'subscription.id');

            return PaymentResult::success($amount, $currency, 'Payment confirmed by Bachs.', $externalId, [
                'gateway' => $this->name(),
                'status' => $status,
                'payment_status' => $paymentStatus,
                'provider_subscription_id' => is_string($subscriptionId) ? $subscriptionId : null,
                'gateway_customer_id' => data_get($data, 'customer_id')
                    ?? data_get($data, 'customer.customer_id'),
                'current_period_end' => data_get($data, 'current_period_end')
                    ?? data_get($data, 'subscription.current_period_end'),
                'auto_renew' => filled($subscriptionId),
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

    /**
     * Fetch the authoritative subscription state from Bachs.
     *
     * @return array<string, mixed>|null
     */
    public function fetchSubscription(string $subscriptionId): ?array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Bachs is not configured yet.');
        }

        $response = $this->client()->get('/v1/subscriptions/'.rawurlencode($subscriptionId));

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            throw new RuntimeException($this->errorMessage($response->json(), 'Could not load the Bachs subscription.'));
        }

        $data = $response->json();

        if (isset($data['data']) && is_array($data['data'])) {
            $data = $data['data'];
        }

        return is_array($data) ? $data : null;
    }

    public function cancelSubscription(Subscription $subscription): void
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Bachs is not configured yet.');
        }

        $id = (string) $subscription->provider_subscription_id;

        if ($id === '') {
            return;
        }

        $response = $this->client()->delete('/v1/subscriptions/'.rawurlencode($id), [
            'cancel_at_period_end' => true,
            'reason' => 'Customer requested cancellation',
        ]);

        if (! $response->successful()) {
            throw new RuntimeException($this->errorMessage($response->json(), 'Bachs could not cancel the subscription.'));
        }
    }

    public function createProduct(Plan $plan): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Bachs is not configured yet.');
        }

        $interval = match ($plan->billing_period) {
            'weekly' => 'week',
            'yearly' => 'year',
            default => 'month',
        };

        $response = $this->client()->post('/v1/products', [
            'name' => $plan->name,
            'price' => [
                'currency' => strtoupper((string) $plan->currency),
                'amount' => number_format((float) $plan->price, 2, '.', ''),
            ],
            'billing_cycle' => ['interval' => $interval, 'frequency' => 1],
            'metadata' => ['plan' => $plan->slug],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException($this->errorMessage($response->json(), 'Bachs could not create the product.'));
        }

        $productId = (string) $response->json('id');

        if ($productId === '') {
            throw new RuntimeException('Bachs did not return a product id.');
        }

        return $productId;
    }

    private function customerEmail(User $user): string
    {
        $email = trim((string) $user->email);

        if (! $this->isReservedEmail($email)) {
            return $email;
        }

        if (! $this->isSandbox()) {
            throw new RuntimeException('Bachs requires a real email address. Reserved test addresses such as .test cannot be used in live checkout.');
        }

        $sandboxEmail = trim((string) ($this->sandboxEmail ?: config('plans.bachs.sandbox_email', 'sandbox@betly.app')));

        if (! $this->isReservedEmail($sandboxEmail)) {
            return $sandboxEmail;
        }

        throw new RuntimeException('Set BACHS_SANDBOX_EMAIL to a real email address so Bachs sandbox checkout can accept demo accounts.');
    }

    private function isSandbox(): bool
    {
        return str_starts_with((string) $this->secretKey, 'sk_sandbox_')
            || str_contains($this->baseUrl, 'sandbox');
    }

    private function isReservedEmail(string $email): bool
    {
        $domain = strtolower((string) substr(strrchr($email, '@') ?: '', 1));

        if ($domain === '') {
            return false;
        }

        if (in_array($domain, ['localhost', 'example.com', 'example.net', 'example.org'], true)) {
            return true;
        }

        if (filter_var($domain, FILTER_VALIDATE_IP) !== false) {
            return true;
        }

        foreach (['test', 'invalid', 'localhost', 'local', 'example'] as $tld) {
            if (str_ends_with($domain, '.'.$tld)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string>  $query
     */
    private function withQuery(string $url, array $query): string
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['host'])) {
            return $url;
        }

        parse_str($parts['query'] ?? '', $existing);

        $build = ($parts['scheme'] ?? 'https').'://'.$parts['host'];
        $build .= isset($parts['port']) ? ':'.$parts['port'] : '';
        $build .= $parts['path'] ?? '';
        $build .= '?'.http_build_query(array_merge($existing, $query));

        return $build;
    }

    private function isPublicUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return false;
        }

        $host = strtolower($host);

        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            return false;
        }

        if (str_ends_with($host, '.local') || str_ends_with($host, '.test') || str_ends_with($host, '.localhost')) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        return true;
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
