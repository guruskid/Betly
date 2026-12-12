<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RecurringBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_paystack_subscription_create_activates_auto_renewal(): void
    {
        $this->seed();
        config()->set('plans.paystack.secret_key', 'sk_test_recurring');

        $user = User::factory()->create(['email' => 'member@example.com']);
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $plan->setGatewayPriceId('paystack', 'PLN_WEEKLY');
        $plan->save();

        $this->paystackWebhook('subscription.create', [
            'subscription_code' => 'SUB_test123',
            'status' => 'active',
            'next_payment_date' => now()->addWeek()->toIso8601String(),
            'plan' => ['plan_code' => 'PLN_WEEKLY'],
            'customer' => ['email' => $user->email, 'customer_code' => 'CUS_test123'],
        ])->assertOk();

        $subscription = Subscription::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertSame('active', $subscription->status);
        $this->assertSame('SUB_test123', $subscription->provider_subscription_id);
        $this->assertSame('CUS_test123', $subscription->gateway_customer_id);
        $this->assertTrue($subscription->auto_renew);
        $this->assertTrue($subscription->ends_at->isFuture());
    }

    public function test_paystack_renewal_charge_extends_the_subscription_and_records_the_payment(): void
    {
        $this->seed();
        config()->set('plans.paystack.secret_key', 'sk_test_recurring');

        $user = User::factory()->create(['email' => 'member@example.com']);
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $plan->setGatewayPriceId('paystack', 'PLN_WEEKLY');
        $plan->save();

        $this->paystackWebhook('subscription.create', [
            'subscription_code' => 'SUB_renew123',
            'status' => 'active',
            'next_payment_date' => now()->addDay()->toIso8601String(),
            'plan' => ['plan_code' => 'PLN_WEEKLY'],
            'customer' => ['email' => $user->email, 'customer_code' => 'CUS_renew123'],
        ])->assertOk();

        $this->paystackWebhook('charge.success', [
            'id' => 9001,
            'reference' => 'PAYSTACK-RENEW-1',
            'amount' => 500000,
            'currency' => 'NGN',
            'subscription_code' => 'SUB_renew123',
            'plan' => ['plan_code' => 'PLN_WEEKLY'],
            'customer' => ['email' => $user->email, 'customer_code' => 'CUS_renew123'],
            'subscription' => ['next_payment_date' => now()->addWeek()->toIso8601String()],
        ])->assertOk();

        $subscription = Subscription::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertTrue($subscription->ends_at->isAfter(now()->addDays(6)));

        $this->assertDatabaseHas('payment_checkouts', [
            'reference' => 'PAYSTACK-RENEW-1',
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'subscription_id' => $subscription->id,
            'status' => 'completed',
        ]);
    }

    public function test_bachs_subscription_and_invoice_events_activate_and_extend_access(): void
    {
        $this->seed();
        config()->set('plans.bachs.secret_key', 'sk_bachs');

        $user = User::factory()->create(['email' => 'bachs-member@example.com']);
        $plan = Plan::where('slug', 'pro-monthly')->firstOrFail();
        $plan->setGatewayPriceId('bachs', 'prod_monthly');
        $plan->save();

        $periodEnd = now()->addMonth();
        $newPeriodEnd = now()->addMonths(2);

        Http::fake([
            'https://api.bachs.io/v1/subscriptions/sub_bachs123' => Http::sequence()
                ->push([
                    'id' => 'sub_bachs123',
                    'status' => 'active',
                    'current_period_end' => $periodEnd->toIso8601String(),
                    'cancel_at_period_end' => false,
                    'product' => ['id' => 'prod_monthly'],
                    'customer' => ['email' => $user->email, 'customer_id' => 'cust_bachs123'],
                    'metadata' => ['user_id' => (string) $user->id],
                ])
                ->push([
                    'id' => 'sub_bachs123',
                    'status' => 'active',
                    'current_period_end' => $newPeriodEnd->toIso8601String(),
                    'cancel_at_period_end' => false,
                    'product' => ['id' => 'prod_monthly'],
                    'customer' => ['email' => $user->email, 'customer_id' => 'cust_bachs123'],
                    'metadata' => ['user_id' => (string) $user->id],
                ]),
        ]);

        $this->bachsWebhook('customer.subscription.created', [
            'id' => 'sub_bachs123',
            'status' => 'active',
            'current_period_end' => $periodEnd->toIso8601String(),
            'cancel_at_period_end' => false,
            'product' => ['id' => 'prod_monthly'],
            'customer' => ['email' => $user->email, 'customer_id' => 'cust_bachs123'],
            'metadata' => ['user_id' => (string) $user->id],
        ])->assertOk();

        $subscription = Subscription::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('sub_bachs123', $subscription->provider_subscription_id);
        $this->assertTrue($subscription->auto_renew);

        $this->bachsWebhook('invoice.paid', [
            'id' => 'inv_1',
            'subscription_id' => 'sub_bachs123',
            'amount' => '15000.00',
            'currency' => 'NGN',
            'current_period_end' => $newPeriodEnd->toIso8601String(),
        ])->assertOk();

        $this->assertTrue($subscription->fresh()->ends_at->isAfter(now()->addMonths(1)));
        $this->assertDatabaseHas('payment_checkouts', [
            'reference' => 'BACHS-RENEW-'.$subscription->id.'-'.$subscription->fresh()->ends_at->timestamp,
            'subscription_id' => $subscription->id,
            'status' => 'completed',
        ]);
    }

    public function test_unsigned_bachs_webhook_uses_the_api_state_not_the_payload(): void
    {
        $this->seed();
        config()->set('plans.bachs.secret_key', 'sk_test_bachs');

        $user = User::factory()->create(['email' => 'api-state@example.com']);
        $plan = Plan::where('slug', 'pro-monthly')->firstOrFail();
        $plan->setGatewayPriceId('bachs', 'prod_api_state');
        $plan->save();

        Http::fake([
            'https://api.bachs.io/v1/subscriptions/sub_api_state' => Http::response([
                'id' => 'sub_api_state',
                'status' => 'active',
                'current_period_end' => now()->addMonth()->toIso8601String(),
                'cancel_at_period_end' => false,
                'product' => ['id' => 'prod_api_state'],
                'customer' => ['email' => $user->email, 'customer_id' => 'cust_api_state'],
                'metadata' => ['user_id' => (string) $user->id],
            ]),
        ]);

        $this->postJson('/webhooks/bachs', [
            'id' => 'evt_forged',
            'type' => 'customer.subscription.updated',
            'data' => [
                'id' => 'sub_api_state',
                'status' => 'canceled',
                'product' => ['id' => 'prod_attacker'],
            ],
        ])->assertOk();

        $subscription = Subscription::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('sub_api_state', $subscription->provider_subscription_id);
        $this->assertTrue($subscription->auto_renew);
    }

    public function test_bachs_payment_failure_keeps_access_until_the_period_ends(): void
    {
        $this->seed();
        config()->set('plans.bachs.secret_key', 'sk_bachs');

        $user = User::factory()->create(['email' => 'pastdue@example.com']);
        $plan = Plan::where('slug', 'pro-monthly')->firstOrFail();
        $plan->setGatewayPriceId('bachs', 'prod_pastdue');
        $plan->save();

        $subscription = Subscription::query()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'provider' => 'bachs',
            'provider_subscription_id' => 'sub_pastdue',
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->addDays(20),
            'auto_renew' => true,
        ]);

        Http::fake([
            'https://api.bachs.io/v1/subscriptions/sub_pastdue' => Http::response([
                'id' => 'sub_pastdue',
                'status' => 'past_due',
                'current_period_end' => now()->addDays(20)->toIso8601String(),
                'cancel_at_period_end' => false,
                'product' => ['id' => 'prod_pastdue'],
                'customer' => ['email' => $user->email, 'customer_id' => 'cust_pastdue'],
                'metadata' => ['user_id' => (string) $user->id],
            ]),
        ]);

        $this->bachsWebhook('invoice.payment_failed', [
            'id' => 'inv_failed',
            'subscription_id' => 'sub_pastdue',
        ])->assertOk();

        $subscription->refresh();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('past_due', data_get($subscription->meta, 'payment_status'));
        $this->assertTrue($subscription->isActive());
    }

    public function test_payment_plan_sync_stores_provider_codes(): void
    {
        $this->seed();
        config()->set('plans.paystack.secret_key', 'sk_sync');
        config()->set('plans.paystack.base_url', 'https://api.paystack.co');

        Http::fake([
            'https://api.paystack.co/plan' => Http::sequence()
                ->push(['status' => true, 'data' => ['plan_code' => 'PLN_WEEKLY']])
                ->push(['status' => true, 'data' => ['plan_code' => 'PLN_MONTHLY']])
                ->push(['status' => true, 'data' => ['plan_code' => 'PLN_YEARLY']]),
        ]);

        $this->artisan('betly:sync-payment-plans')->assertExitCode(0);

        $this->assertSame('PLN_WEEKLY', Plan::where('slug', 'pro-weekly')->firstOrFail()->gatewayPriceId('paystack'));
        $this->assertSame('PLN_MONTHLY', Plan::where('slug', 'pro-monthly')->firstOrFail()->gatewayPriceId('paystack'));
        $this->assertSame('PLN_YEARLY', Plan::where('slug', 'pro-yearly')->firstOrFail()->gatewayPriceId('paystack'));
    }

    public function test_a_late_renewal_for_a_replaced_plan_is_ignored(): void
    {
        $this->seed();
        config()->set('plans.paystack.secret_key', 'sk_test_recurring');

        $user = User::factory()->create(['email' => 'switched@example.com']);
        $weekly = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $monthly = Plan::where('slug', 'pro-monthly')->firstOrFail();
        $weekly->setGatewayPriceId('paystack', 'PLN_WEEKLY');
        $weekly->save();

        $old = Subscription::query()->create([
            'user_id' => $user->id,
            'plan_id' => $weekly->id,
            'status' => 'cancelled',
            'provider' => 'paystack',
            'provider_subscription_id' => 'SUB_OLD_PLAN',
            'starts_at' => now()->subWeeks(2),
            'ends_at' => now()->subDay(),
            'cancelled_at' => now()->subDay(),
            'auto_renew' => false,
        ]);

        Subscription::query()->create([
            'user_id' => $user->id,
            'plan_id' => $monthly->id,
            'status' => 'active',
            'provider' => 'paystack',
            'provider_subscription_id' => 'SUB_NEW_PLAN',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'auto_renew' => true,
        ]);

        $this->paystackWebhook('charge.success', [
            'id' => 9100,
            'reference' => 'PAYSTACK-OLD-RENEW',
            'amount' => 500000,
            'currency' => 'NGN',
            'subscription_code' => 'SUB_OLD_PLAN',
            'plan' => ['plan_code' => 'PLN_WEEKLY'],
            'customer' => ['email' => $user->email, 'customer_code' => 'CUS_OLD'],
            'subscription' => ['next_payment_date' => now()->addWeek()->toIso8601String()],
        ])->assertOk();

        $this->assertSame('cancelled', $old->fresh()->status);
        $this->assertDatabaseMissing('payment_checkouts', ['reference' => 'PAYSTACK-OLD-RENEW']);
    }

    public function test_web_cancel_turns_off_paystack_auto_renew_and_keeps_access(): void
    {
        $this->seed();
        config()->set('plans.paystack.secret_key', 'sk_cancel');

        $user = User::factory()->create();
        $plan = Plan::where('slug', 'pro-monthly')->firstOrFail();
        $subscription = Subscription::query()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'provider' => 'paystack',
            'provider_reference' => 'PREDIT-CANCEL',
            'provider_subscription_id' => 'SUB_CANCEL',
            'starts_at' => now()->subWeek(),
            'ends_at' => now()->addWeeks(3),
            'auto_renew' => true,
            'meta' => ['email_token' => 'EMAIL_TOKEN_1'],
        ]);

        Http::fake([
            'https://api.paystack.co/subscription/disable' => Http::response(['status' => true]),
        ]);

        $this->actingAs($user)
            ->post(route('billing.subscription.cancel'))
            ->assertRedirect()
            ->assertSessionHas('success');

        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.paystack.co/subscription/disable'
            && $request['code'] === 'SUB_CANCEL'
            && $request['token'] === 'EMAIL_TOKEN_1');

        $subscription->refresh();
        $this->assertTrue($subscription->cancel_at_period_end);
        $this->assertSame('active', $subscription->status);
        $this->assertTrue($subscription->isActive());
    }

    public function test_mobile_cancel_turns_off_auto_renew(): void
    {
        $this->seed();
        config()->set('plans.bachs.secret_key', 'sk_bachs');

        $user = User::factory()->create();
        $plan = Plan::where('slug', 'pro-monthly')->firstOrFail();
        $subscription = Subscription::query()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'provider' => 'bachs',
            'provider_subscription_id' => 'sub_mobile_cancel',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'auto_renew' => true,
        ]);

        Http::fake([
            'https://api.bachs.io/v1/subscriptions/sub_mobile_cancel' => Http::response([
                'id' => 'sub_mobile_cancel',
                'status' => 'active',
                'cancel_at_period_end' => true,
            ]),
        ]);

        $token = 'predit_'.str()->random(40);
        $user->mobileAccessTokens()->create([
            'token_hash' => hash('sha256', $token),
            'name' => 'Test device',
            'expires_at' => now()->addDay(),
        ]);

        $this->withToken($token)
            ->postJson('/api/v1/mobile/billing/subscription/cancel')
            ->assertOk()
            ->assertJsonPath('data.cancel_at_period_end', true)
            ->assertJsonPath('data.user.plan.cancel_at_period_end', true);

        $this->assertTrue($subscription->fresh()->cancel_at_period_end);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function paystackWebhook(string $event, array $data): TestResponse
    {
        $payload = (string) json_encode(['event' => $event, 'data' => $data]);
        $signature = hash_hmac('sha512', $payload, 'sk_test_recurring');

        return $this->call(
            'POST',
            '/webhooks/paystack',
            server: [
                'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
                'CONTENT_TYPE' => 'application/json',
            ],
            content: $payload,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function bachsWebhook(string $event, array $data): TestResponse
    {
        return $this->postJson('/webhooks/bachs', [
            'id' => 'evt_'.str()->random(8),
            'type' => $event,
            'data' => $data,
        ]);
    }
}
