<?php

namespace Tests\Feature;

use App\Models\MobileAccessToken;
use App\Models\PaymentCheckout;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BachsGateway;
use App\Services\Billing\BillingService;
use App\Services\Billing\PaymentGateway;
use App\Services\Billing\PaymentGatewayManager;
use App\Services\Billing\PaymentResult;
use App\Services\Billing\PaymentSession;
use App\Services\Billing\PaystackService;
use App\Services\Billing\SubscriptionCancellationGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class BillingGatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_paystack_gateway_initializes_and_verifies_a_transaction(): void
    {
        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/abc',
                    'access_code' => 'access_abc',
                    'reference' => 'PREDIT-TEST',
                ],
            ]),
            'https://api.paystack.co/transaction/verify/*' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'amount' => 500000,
                    'currency' => 'NGN',
                    'reference' => 'PREDIT-TEST',
                    'id' => 991,
                    'channel' => 'card',
                ],
            ]),
        ]);

        $this->seed();
        $user = User::factory()->create();
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $gateway = new PaystackService('sk_test_123', 'https://api.paystack.co');

        $session = $gateway->initialize($user, $plan, 'PREDIT-TEST', 'https://betly.example.com/success', 'https://betly.example.com/cancel');

        $this->assertSame('paystack', $session->gateway);
        $this->assertSame('https://checkout.paystack.com/abc', $session->authorizationUrl);
        $this->assertSame('access_abc', $session->externalId);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.paystack.co/transaction/initialize'
            && $request['amount'] === 500000
            && $request['reference'] === 'PREDIT-TEST'
            && $request['callback_url'] === 'https://betly.example.com/success');

        $checkout = PaymentCheckout::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'gateway' => 'paystack',
            'reference' => 'PREDIT-TEST',
            'external_id' => 'access_abc',
            'authorization_url' => 'https://checkout.paystack.com/abc',
            'amount' => $plan->price,
            'currency' => $plan->currency,
            'status' => 'pending',
        ]);

        $result = $gateway->verify($checkout);

        $this->assertTrue($result->successful);
        $this->assertSame('5000.00', $result->amount);
        $this->assertSame('NGN', $result->currency);
    }

    public function test_bachs_gateway_initializes_and_verifies_a_checkout(): void
    {
        Http::fake([
            'https://api.bachs.io/v1/checkout-sessions' => Http::response([
                'checkout_id' => 'chk_test123',
                'checkout_url' => 'https://checkout.bachs.io/c/test123',
                'status' => 'open',
            ], 201),
            'https://api.bachs.io/v1/checkout-sessions/chk_test123' => Http::response([
                'checkout_id' => 'chk_test123',
                'status' => 'completed',
                'payment_status' => 'succeeded',
                'amount' => '5000.00',
                'currency' => 'NGN',
            ]),
        ]);

        $this->seed();
        $user = User::factory()->create();
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $gateway = new BachsGateway('sk_sandbox_test', 'https://api.bachs.io');

        $session = $gateway->initialize($user, $plan, 'PREDIT-BACHS', 'https://betly.example.com/success', 'https://betly.example.com/cancel');

        $this->assertSame('bachs', $session->gateway);
        $this->assertSame('chk_test123', $session->externalId);
        $this->assertSame('https://checkout.bachs.io/c/test123', $session->authorizationUrl);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.bachs.io/v1/checkout-sessions'
            && $request['pricing']['amount'] === '5000.00'
            && $request['pricing']['currency'] === 'NGN'
            && $request['reference'] === 'PREDIT-BACHS'
            && $request['success_url'] === 'https://betly.example.com/success?reference=PREDIT-BACHS');

        $checkout = PaymentCheckout::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'gateway' => 'bachs',
            'reference' => 'PREDIT-BACHS',
            'external_id' => 'chk_test123',
            'authorization_url' => 'https://checkout.bachs.io/c/test123',
            'amount' => $plan->price,
            'currency' => $plan->currency,
            'status' => 'pending',
        ]);

        $result = $gateway->verify($checkout);

        $this->assertTrue($result->successful);
        $this->assertSame('5000.00', $result->amount);
        $this->assertSame('NGN', $result->currency);
    }

    public function test_bachs_omits_loopback_success_and_cancel_urls(): void
    {
        Http::fake([
            'https://api.bachs.io/v1/checkout-sessions' => Http::response([
                'checkout_id' => 'chk_local',
                'checkout_url' => 'https://checkout.bachs.io/c/local',
                'status' => 'open',
            ], 201),
        ]);

        $this->seed();
        $user = User::factory()->create();
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $gateway = new BachsGateway('sk_sandbox_test', 'https://api.bachs.io');

        $gateway->initialize(
            $user,
            $plan,
            'PREDIT-LOCAL',
            'http://127.0.0.1:8000/billing/callback',
            'http://localhost:8000/pricing',
        );

        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.bachs.io/v1/checkout-sessions'
            && ! array_key_exists('success_url', $request->data())
            && ! array_key_exists('cancel_url', $request->data()));
    }

    public function test_bachs_uses_a_safe_sandbox_email_for_reserved_demo_addresses(): void
    {
        Http::fake([
            'https://api.bachs.io/v1/checkout-sessions' => Http::response([
                'checkout_id' => 'chk_demo',
                'checkout_url' => 'https://checkout.bachs.io/c/demo',
                'status' => 'open',
            ], 201),
        ]);

        config()->set('plans.bachs.sandbox_email', 'qa-sandbox@betly.app');

        $this->seed();
        $user = User::factory()->create(['email' => 'demo@betly.test']);
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $gateway = new BachsGateway('sk_sandbox_test', 'https://api.bachs.io');

        $gateway->initialize($user, $plan, 'PREDIT-DEMO', 'https://betly.example.com/success', 'https://betly.example.com/cancel');

        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.bachs.io/v1/checkout-sessions'
            && $request['customer']['email'] === 'qa-sandbox@betly.app');
    }

    public function test_bachs_rejects_reserved_emails_on_a_live_key(): void
    {
        $this->seed();
        $user = User::factory()->create(['email' => 'demo@betly.test']);
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $gateway = new BachsGateway('sk_live_test', 'https://api.bachs.io');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Bachs requires a real email address');

        $gateway->initialize($user, $plan, 'PREDIT-LIVE', 'https://betly.example.com/success', 'https://betly.example.com/cancel');
    }

    public function test_the_manager_only_selects_configured_gateways(): void
    {
        $configured = new FakePaymentGateway('configured', true);
        $disabled = new FakePaymentGateway('disabled', false);
        $manager = new PaymentGatewayManager([$disabled, $configured]);

        $this->assertCount(1, $manager->available());

        for ($attempt = 0; $attempt < 25; $attempt++) {
            $this->assertSame('configured', $manager->pick()->name());
        }
    }

    public function test_placeholder_keys_do_not_make_a_gateway_look_configured(): void
    {
        $paystack = new PaystackService('REPLACE_PAYSTACK_SECRET_KEY', 'https://api.paystack.co');
        $bachs = new BachsGateway('REPLACE_BACHS_SECRET_KEY', 'https://api.bachs.io');

        $this->assertFalse($paystack->isConfigured());
        $this->assertFalse($bachs->isConfigured());

        $manager = new PaymentGatewayManager([$paystack, $bachs]);

        $this->assertSame([], $manager->available());
    }

    public function test_a_real_key_still_makes_a_gateway_configured(): void
    {
        $this->assertTrue((new PaystackService('sk_live_abc123', 'https://api.paystack.co'))->isConfigured());
        $this->assertTrue((new BachsGateway('sk_live_abc123', 'https://api.bachs.io'))->isConfigured());
    }

    public function test_the_manager_fails_clearly_when_no_gateway_is_configured(): void
    {
        $manager = new PaymentGatewayManager([new FakePaymentGateway('disabled', false)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No payment gateway is configured');

        $manager->pick();
    }

    public function test_checkout_falls_back_to_another_gateway_when_the_first_fails(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $failing = new FakePaymentGateway('failing', true, failInitialize: true);
        $working = new FakePaymentGateway('working', true);
        $this->app->instance(PaymentGatewayManager::class, new PaymentGatewayManager([$failing, $working]));

        $checkout = app(BillingService::class)->start(
            $user,
            $plan,
            'https://betly.example.com/success',
            'https://betly.example.com/cancel',
        );

        $this->assertSame('working', $checkout->gateway);
        $this->assertSame('https://gateway.test/checkout', $checkout->authorization_url);
    }

    public function test_web_checkout_redirects_to_the_gateway_and_callback_activates_the_plan(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $fake = new FakePaymentGateway('fake', true);
        $this->app->instance(PaymentGatewayManager::class, new PaymentGatewayManager([$fake]));

        $this->actingAs($user)
            ->post(route('billing.checkout', $plan))
            ->assertRedirect('https://gateway.test/checkout');

        $checkout = PaymentCheckout::query()->firstOrFail();
        $this->assertSame('fake', $checkout->gateway);
        $this->assertSame('pending', $checkout->status);

        $this->actingAs($user)
            ->get(route('billing.callback', ['reference' => $checkout->reference]))
            ->assertRedirect(route('dashboard.transactions', ['highlight' => $checkout->reference]))
            ->assertSessionHas('success');

        $this->assertSame('completed', $checkout->fresh()->status);
        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'provider' => 'fake',
        ]);
    }

    public function test_web_checkout_uses_app_url_for_gateway_return_urls(): void
    {
        $this->seed();
        config()->set('app.url', 'https://public.betly.example');
        $user = User::factory()->create();
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $this->app->instance(PaymentGatewayManager::class, new PaymentGatewayManager([
            new FakePaymentGateway('fake', true),
        ]));

        $this->actingAs($user)
            ->post(route('billing.checkout', $plan))
            ->assertRedirect('https://gateway.test/checkout');

        $checkout = PaymentCheckout::query()->firstOrFail();

        $this->assertSame('https://public.betly.example/billing/callback', $checkout->meta['success_url']);
        $this->assertSame('https://public.betly.example/pricing', $checkout->meta['cancel_url']);
    }

    public function test_web_callback_rejects_a_payment_that_belongs_to_another_user(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $this->app->instance(PaymentGatewayManager::class, new PaymentGatewayManager([
            new FakePaymentGateway('fake', true),
        ]));

        $checkout = PaymentCheckout::create([
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'gateway' => 'fake',
            'reference' => 'PREDIT-OWNER',
            'external_id' => 'ext_owner',
            'authorization_url' => 'https://gateway.test/checkout',
            'amount' => $plan->price,
            'currency' => $plan->currency,
            'status' => 'pending',
        ]);

        $this->actingAs($other)
            ->get(route('billing.callback', ['reference' => $checkout->reference]))
            ->assertRedirect(route('pricing'))
            ->assertSessionHas('error');

        $this->assertSame('pending', $checkout->fresh()->status);
    }

    public function test_mobile_can_start_and_verify_a_checkout(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        $plan = Plan::where('slug', 'pro-monthly')->firstOrFail();
        $fake = new FakePaymentGateway('fake', true);
        $this->app->instance(PaymentGatewayManager::class, new PaymentGatewayManager([$fake]));

        $response = $this->withToken($token)
            ->postJson('/api/v1/mobile/billing/checkout', ['plan' => 'pro-monthly'])
            ->assertCreated()
            ->assertJsonPath('data.authorization_url', 'https://gateway.test/checkout')
            ->assertJsonPath('data.plan.slug', 'pro-monthly')
            ->assertJsonStructure(['data' => ['reference', 'authorization_url', 'success_url', 'cancel_url', 'amount', 'currency']]);

        $reference = $response->json('data.reference');

        $this->withToken($token)
            ->postJson("/api/v1/mobile/billing/checkout/{$reference}/verify")
            ->assertOk()
            ->assertJsonPath('data.successful', true)
            ->assertJsonPath('data.user.plan.name', 'Pro Monthly')
            ->assertJsonPath('data.user.plan.premium', true);

        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'provider' => 'fake',
        ]);
    }

    public function test_active_subscriber_cannot_checkout_the_same_plan(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();

        Subscription::query()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'provider' => 'manual',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addWeek(),
        ]);

        $this->actingAs($user)
            ->post(route('billing.checkout', $plan))
            ->assertRedirect(route('pricing'))
            ->assertSessionHas('info');

        $this->assertDatabaseCount('payment_checkouts', 0);
    }

    public function test_plan_switch_page_explains_immediate_replacement_and_lost_time(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $weekly = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $monthly = Plan::where('slug', 'pro-monthly')->firstOrFail();

        Subscription::query()->create([
            'user_id' => $user->id,
            'plan_id' => $weekly->id,
            'status' => 'active',
            'provider' => 'manual',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(6),
        ]);

        $this->app->instance(PaymentGatewayManager::class, new PaymentGatewayManager([
            new FakePaymentGateway('fake', true),
        ]));

        $this->actingAs($user)
            ->get(route('billing.confirm', $monthly))
            ->assertOk()
            ->assertSee('Switch to Pro Monthly')
            ->assertSee('ends as soon as this payment is confirmed')
            ->assertSee('not refunded')
            ->assertSee('Pay NGN 15,000 and switch');
    }

    public function test_pricing_page_labels_switches_for_active_subscribers(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $yearly = Plan::where('slug', 'pro-yearly')->firstOrFail();

        Subscription::query()->create([
            'user_id' => $user->id,
            'plan_id' => $yearly->id,
            'status' => 'active',
            'provider' => 'manual',
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->addMonths(11),
        ]);

        $this->app->instance(PaymentGatewayManager::class, new PaymentGatewayManager([
            new FakePaymentGateway('fake', true),
        ]));

        $this->actingAs($user)
            ->get(route('pricing'))
            ->assertOk()
            ->assertSee('Current plan')
            ->assertSee('Downgrade')
            ->assertSee('Switch to Free at period end')
            ->assertSee('Changing paid plans takes effect immediately');
    }

    public function test_plan_switch_cancels_the_previous_gateway_subscription(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $weekly = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $monthly = Plan::where('slug', 'pro-monthly')->firstOrFail();
        $fake = new FakePaymentGateway('fake', true);

        $old = Subscription::query()->create([
            'user_id' => $user->id,
            'plan_id' => $weekly->id,
            'status' => 'active',
            'provider' => 'fake',
            'provider_subscription_id' => 'OLD-SUB',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(6),
            'auto_renew' => true,
        ]);

        $this->app->instance(PaymentGatewayManager::class, new PaymentGatewayManager([$fake]));

        $this->actingAs($user)
            ->post(route('billing.checkout', $monthly))
            ->assertRedirect('https://gateway.test/checkout');

        $checkout = PaymentCheckout::query()->firstOrFail();

        $this->actingAs($user)
            ->get(route('billing.callback', ['reference' => $checkout->reference]))
            ->assertRedirect(route('dashboard.transactions', ['highlight' => $checkout->reference]));

        $old->refresh();

        $this->assertSame(['OLD-SUB'], $fake->cancelledSubscriptions);
        $this->assertSame('cancelled', $old->status);
        $this->assertFalse($old->auto_renew);
        $this->assertNotNull(data_get($old->meta, 'gateway_cancelled_at'));
        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'plan_id' => $monthly->id,
            'status' => 'active',
        ]);
    }

    public function test_free_downgrade_schedules_the_switch_without_charging(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $weekly = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $free = Plan::where('slug', 'free')->firstOrFail();

        $subscription = Subscription::query()->create([
            'user_id' => $user->id,
            'plan_id' => $weekly->id,
            'status' => 'active',
            'provider' => 'manual',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(6),
        ]);

        $this->actingAs($user)
            ->post(route('billing.checkout', $free))
            ->assertRedirect(route('pricing'))
            ->assertSessionHas('success');

        $subscription->refresh();

        $this->assertTrue($subscription->cancel_at_period_end);
        $this->assertSame('active', $subscription->status);
        $this->assertTrue($subscription->isActive());
        $this->assertDatabaseCount('payment_checkouts', 0);
    }

    public function test_mobile_rejects_checkout_for_the_current_plan(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        $plan = Plan::where('slug', 'pro-monthly')->firstOrFail();

        Subscription::query()->create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'provider' => 'manual',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
        ]);

        $this->withToken($token)
            ->postJson('/api/v1/mobile/billing/checkout', ['plan' => 'pro-monthly'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'You are already on the Pro Monthly plan.');
    }

    public function test_mobile_verify_rejects_an_unknown_reference(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $token = $this->tokenFor($user);

        $this->withToken($token)
            ->postJson('/api/v1/mobile/billing/checkout/PREDIT-MISSING/verify')
            ->assertNotFound();
    }

    private function tokenFor(User $user): string
    {
        $plain = 'predit_'.Str::random(64);

        MobileAccessToken::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $plain),
            'name' => 'Test',
            'expires_at' => now()->addDay(),
        ]);

        return $plain;
    }
}

class FakePaymentGateway implements PaymentGateway, SubscriptionCancellationGateway
{
    /** @var array<int, string> */
    public array $cancelledSubscriptions = [];

    public function __construct(
        private readonly string $name,
        private readonly bool $configured,
        private readonly ?PaymentResult $result = null,
        private readonly bool $failInitialize = false,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function initialize(
        User $user,
        Plan $plan,
        string $reference,
        string $successUrl,
        string $cancelUrl,
    ): PaymentSession {
        if ($this->failInitialize) {
            throw new RuntimeException('The fake gateway could not start a checkout.');
        }

        return new PaymentSession(
            gateway: $this->name,
            reference: $reference,
            externalId: 'ext_'.$reference,
            authorizationUrl: 'https://gateway.test/checkout',
            amount: (string) $plan->price,
            currency: (string) $plan->currency,
            meta: ['success_url' => $successUrl, 'cancel_url' => $cancelUrl],
        );
    }

    public function verify(PaymentCheckout $checkout): PaymentResult
    {
        return $this->result ?? PaymentResult::success(
            (string) $checkout->amount,
            (string) $checkout->currency,
            'Payment confirmed by the fake gateway.',
            $checkout->external_id,
        );
    }

    public function cancelSubscription(Subscription $subscription): void
    {
        $this->cancelledSubscriptions[] = (string) $subscription->provider_subscription_id;
    }
}
