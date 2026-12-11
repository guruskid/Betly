<?php

namespace App\Http\Controllers;

use App\Models\PaymentCheckout;
use App\Services\Billing\BillingService;
use App\Services\Billing\RecurringBillingService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

class BillingWebhookController extends Controller
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly RecurringBillingService $recurring,
    ) {}

    /**
     * Paystack signs every delivery with HMAC-SHA512 of the raw body.
     */
    public function paystack(Request $request): Response
    {
        $secret = (string) config('plans.paystack.secret_key');
        $signature = (string) $request->header('x-paystack-signature', '');
        $rawBody = $request->getContent();

        if ($secret === '' || $signature === '' || ! hash_equals(hash_hmac('sha512', $rawBody, $secret), $signature)) {
            Log::warning('Paystack webhook rejected: invalid signature');

            return response('Invalid signature', 400);
        }

        $payload = json_decode($rawBody, true);

        if (! is_array($payload)) {
            return response('Invalid payload', 400);
        }

        $event = (string) ($payload['event'] ?? '');
        $data = (array) ($payload['data'] ?? []);

        if ($event === 'charge.success') {
            $reference = (string) data_get($data, 'reference', '');

            $checkout = $reference === ''
                ? null
                : PaymentCheckout::query()->with('plan')->where('reference', $reference)->first();

            if ($checkout) {
                return $this->fulfil($checkout, 'paystack');
            }
        }

        return $this->recurring('paystack', fn () => $this->recurring->handlePaystackEvent($event, $data));
    }

    /**
     * Bachs only asks for a URL. The delivery is treated as a trigger: every
     * state change is re-fetched from the authenticated Bachs API before it is
     * applied, so a forged payload cannot grant access.
     */
    public function bachs(Request $request): Response
    {
        $rawBody = $request->getContent();
        $secret = (string) config('plans.bachs.webhook_secret');

        if ($secret !== '' && ! $this->validBachsSignature($request, $rawBody, $secret)) {
            Log::warning('Bachs webhook rejected: invalid or stale signature');

            return response('Invalid signature', 400);
        }

        $payload = json_decode($rawBody, true);

        if (! is_array($payload)) {
            return response('Invalid payload', 400);
        }

        $event = (string) ($payload['type'] ?? '');
        $subscriptionEvents = [
            'customer.subscription.created',
            'customer.subscription.updated',
            'customer.subscription.deleted',
            'invoice.paid',
            'invoice.payment_failed',
        ];

        if (in_array($event, $subscriptionEvents, true)) {
            return $this->recurring('bachs', fn () => $this->recurring->handleBachsEvent($event, $payload));
        }

        if (! in_array($event, ['checkout.completed', 'checkout.expired', 'collection.succeeded', 'collection.failed'], true)) {
            return response('Ignored', 200);
        }

        $reference = (string) (data_get($payload, 'data.reference')
            ?? data_get($payload, 'data.metadata.reference')
            ?? '');
        $externalId = (string) (data_get($payload, 'data.checkout_id')
            ?? data_get($payload, 'data.id')
            ?? '');

        $checkout = PaymentCheckout::query()
            ->with('plan')
            ->when($reference !== '', fn ($query) => $query->where('reference', $reference))
            ->when($reference === '' && $externalId !== '', fn ($query) => $query->where('external_id', $externalId))
            ->first();

        if (! $checkout) {
            $subscriptionId = (string) (data_get($payload, 'data.subscription_id')
                ?? data_get($payload, 'data.subscription.id')
                ?? '');

            if ($subscriptionId !== '') {
                return $this->recurring('bachs', fn () => $this->recurring->syncBachsSubscription($subscriptionId, $event));
            }

            Log::warning('Bachs webhook for unknown checkout', [
                'reference' => $reference,
                'external_id' => $externalId,
            ]);

            return response('Unknown checkout', 200);
        }

        return $this->fulfil($checkout, 'bachs');
    }

    private function recurring(string $gateway, callable $handler): Response
    {
        try {
            $handler();
        } catch (Throwable $exception) {
            report($exception);

            return response('Webhook processing failed', 503);
        }

        Log::info('Recurring billing webhook processed', ['gateway' => $gateway]);

        return response('OK', 200);
    }

    private function validBachsSignature(Request $request, string $rawBody, string $secret): bool
    {
        $header = (string) $request->header('X-Bachs-Signature-V2', '');

        if ($header !== '') {
            $parts = collect(explode(',', $header))
                ->mapWithKeys(function (string $part): array {
                    $pair = explode('=', trim($part), 2);

                    return count($pair) === 2 ? [$pair[0] => $pair[1]] : [];
                });

            $timestamp = (int) $parts->get('t', 0);

            if ($timestamp === 0 || abs(time() - $timestamp) > 300) {
                return false;
            }

            $expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);
            $signatures = collect(explode(',', $header))
                ->filter(fn (string $part): bool => str_starts_with(trim($part), 'v1='))
                ->map(fn (string $part): string => substr(trim($part), 3));

            return $signatures->contains(fn (string $signature): bool => hash_equals($expected, $signature));
        }

        $timestamp = (int) $request->header('X-Bachs-Timestamp', 0);
        $signature = (string) $request->header('X-Bachs-Signature', '');

        if ($timestamp === 0 || $signature === '' || abs(time() - $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);

        return hash_equals($expected, $signature);
    }

    private function fulfil(PaymentCheckout $checkout, string $gateway): Response
    {
        try {
            $result = $this->billing->verify($checkout);
        } catch (Throwable $exception) {
            report($exception);

            // Let the provider retry: the payment is still unconfirmed.
            return response('Verification failed', 503);
        }

        Log::info('Billing webhook processed', [
            'gateway' => $gateway,
            'reference' => $checkout->reference,
            'successful' => $result->successful,
            'status' => $result->status,
        ]);

        return response('OK', 200);
    }
}
