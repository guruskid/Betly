<?php

namespace Tests\Feature;

use App\Models\PaymentCheckout;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BillingWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_paystack_webhook_rejects_an_invalid_signature(): void
    {
        config()->set('plans.paystack.secret_key', 'sk_test_webhook');

        $this->call(
            'POST',
            '/webhooks/paystack',
            server: ['HTTP_X_PAYSTACK_SIGNATURE' => 'invalid', 'CONTENT_TYPE' => 'application/json'],
            content: '{"event":"charge.success"}',
        )->assertStatus(400);
    }

    public function test_paystack_webhook_verifies_and_activates_the_checkout(): void
    {
        $this->seed();
        config()->set('plans.paystack.secret_key', 'sk_test_webhook');

        $user = User::factory()->create();
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $checkout = $this->checkout($user, $plan, 'paystack', 'PREDIT-WEBHOOK-1');

        Http::fake([
            'https://api.paystack.co/transaction/verify/PREDIT-WEBHOOK-1' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'amount' => 500000,
                    'currency' => 'NGN',
                    'reference' => 'PREDIT-WEBHOOK-1',
                    'id' => 991,
                    'channel' => 'card',
                ],
            ]),
        ]);

        $payload = (string) json_encode([
            'event' => 'charge.success',
            'data' => ['reference' => 'PREDIT-WEBHOOK-1'],
        ]);
        $signature = hash_hmac('sha512', $payload, 'sk_test_webhook');

        $this->call(
            'POST',
            '/webhooks/paystack',
            server: [
                'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
                'CONTENT_TYPE' => 'application/json',
            ],
            content: $payload,
        )->assertOk();

        $this->assertSame('completed', $checkout->fresh()->status);
        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'provider' => 'paystack',
            'provider_reference' => 'PREDIT-WEBHOOK-1',
        ]);
    }

    public function test_bachs_webhook_rejects_an_invalid_signature_when_a_secret_is_configured(): void
    {
        config()->set('plans.bachs.webhook_secret', 'whsec_test');

        $this->postJson('/webhooks/bachs', [
            'type' => 'checkout.completed',
            'data' => [],
        ])->assertStatus(400);
    }

    public function test_bachs_webhook_accepts_a_valid_signature_and_verifies_the_checkout(): void
    {
        $this->seed();
        config()->set('plans.bachs.secret_key', 'sk_test_bachs');
        config()->set('plans.bachs.webhook_secret', 'whsec_test');

        $user = User::factory()->create();
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $checkout = $this->checkout($user, $plan, 'bachs', 'PREDIT-SIGNED-1', 'chk_signed_1');

        Http::fake([
            'https://api.bachs.io/v1/checkout-sessions/chk_signed_1' => Http::response([
                'checkout_id' => 'chk_signed_1',
                'status' => 'completed',
                'payment_status' => 'succeeded',
                'amount' => '5000.00',
                'currency' => 'NGN',
            ]),
        ]);

        $payload = (string) json_encode([
            'id' => 'evt_signed',
            'type' => 'checkout.completed',
            'data' => ['checkout_id' => 'chk_signed_1'],
        ]);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');

        $this->call(
            'POST',
            '/webhooks/bachs',
            server: [
                'HTTP_X_BACHS_SIGNATURE_V2' => "t={$timestamp},v1={$signature}",
                'CONTENT_TYPE' => 'application/json',
            ],
            content: $payload,
        )->assertOk();

        $this->assertSame('completed', $checkout->fresh()->status);
    }

    public function test_unsigned_bachs_webhook_still_verifies_the_checkout_with_the_api(): void
    {
        $this->seed();
        config()->set('plans.bachs.secret_key', 'sk_test_bachs');

        $user = User::factory()->create();
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $checkout = $this->checkout($user, $plan, 'bachs', 'PREDIT-UNSIGNED-1', 'chk_unsigned_1');

        Http::fake([
            'https://api.bachs.io/v1/checkout-sessions/chk_unsigned_1' => Http::response([
                'checkout_id' => 'chk_unsigned_1',
                'status' => 'completed',
                'payment_status' => 'succeeded',
                'amount' => '5000.00',
                'currency' => 'NGN',
            ]),
        ]);

        $this->postJson('/webhooks/bachs', [
            'id' => 'evt_unsigned',
            'type' => 'checkout.completed',
            'data' => ['checkout_id' => 'chk_unsigned_1'],
        ])->assertOk();

        $this->assertSame('completed', $checkout->fresh()->status);
        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);
    }

    public function test_reconciliation_confirms_a_pending_checkout_when_the_callback_was_missed(): void
    {
        $this->seed();
        config()->set('plans.paystack.secret_key', 'sk_test_webhook');

        $user = User::factory()->create();
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $checkout = $this->checkout($user, $plan, 'paystack', 'PREDIT-RECONCILE-1');
        $checkout->forceFill([
            'created_at' => now()->subMinutes(30),
            'updated_at' => now()->subMinutes(30),
        ])->save();

        Http::fake([
            'https://api.paystack.co/transaction/verify/PREDIT-RECONCILE-1' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'amount' => 500000,
                    'currency' => 'NGN',
                    'reference' => 'PREDIT-RECONCILE-1',
                    'id' => 992,
                ],
            ]),
        ]);

        $this->artisan('betly:reconcile-payments --minutes=15')
            ->assertExitCode(0);

        $this->assertSame('completed', $checkout->fresh()->status);
        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);
    }

    private function checkout(
        User $user,
        Plan $plan,
        string $gateway,
        string $reference,
        ?string $externalId = null,
    ): PaymentCheckout {
        return PaymentCheckout::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'gateway' => $gateway,
            'reference' => $reference,
            'external_id' => $externalId,
            'authorization_url' => 'https://gateway.test/checkout',
            'amount' => $plan->price,
            'currency' => $plan->currency,
            'status' => 'pending',
        ]);
    }
}
