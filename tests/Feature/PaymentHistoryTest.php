<?php

namespace Tests\Feature;

use App\Models\MobileAccessToken;
use App\Models\PaymentCheckout;
use App\Models\Plan;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_sees_only_their_transactions_and_a_confirmation_dialog(): void
    {
        $this->seed();
        $user = User::factory()->create(['email_verified_at' => now()]);
        $other = User::factory()->create();
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();

        $paid = $this->checkout($user, $plan, 'PREDIT-MINE', 'completed');
        $this->checkout($other, $plan, 'PREDIT-THEIRS', 'completed');

        $this->actingAs($user)
            ->get(route('dashboard.transactions'))
            ->assertOk()
            ->assertSee('PREDIT-MINE')
            ->assertDontSee('PREDIT-THEIRS')
            ->assertSee($plan->name)
            ->assertSee('5,000.00');

        $this->actingAs($user)
            ->get(route('dashboard.transactions', ['highlight' => $paid->reference]))
            ->assertOk()
            ->assertSee('Payment confirmed')
            ->assertSee('PREDIT-MINE');
    }

    public function test_transaction_history_filters_by_status_and_date(): void
    {
        $this->seed();
        $user = User::factory()->create(['email_verified_at' => now()]);
        $plan = Plan::where('slug', 'pro-monthly')->firstOrFail();

        $old = $this->checkout($user, $plan, 'PREDIT-OLD', 'completed');
        $old->forceFill(['created_at' => now()->subDays(20)])->save();

        $new = $this->checkout($user, $plan, 'PREDIT-NEW', 'pending');

        $this->actingAs($user)
            ->get(route('dashboard.transactions', ['status' => 'pending']))
            ->assertOk()
            ->assertSee('PREDIT-NEW')
            ->assertDontSee('PREDIT-OLD');

        $this->actingAs($user)
            ->get(route('dashboard.transactions', [
                'from' => now()->subDays(2)->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('PREDIT-NEW')
            ->assertDontSee('PREDIT-OLD');
    }

    public function test_admin_revenue_page_totals_confirmed_payments(): void
    {
        $this->seed();
        $admin = User::factory()->create([
            'role_id' => Role::where('slug', Role::ADMIN)->value('id'),
            'email_verified_at' => now(),
        ]);
        $customer = User::factory()->create();
        $weekly = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $monthly = Plan::where('slug', 'pro-monthly')->firstOrFail();

        $this->checkout($customer, $weekly, 'PREDIT-REV-1', 'completed');
        $this->checkout($customer, $monthly, 'PREDIT-REV-2', 'completed');
        $this->checkout($customer, $monthly, 'PREDIT-REV-PENDING', 'pending');

        $this->actingAs($admin)
            ->get(route('admin.revenue'))
            ->assertOk()
            ->assertSee('PREDIT-REV-1')
            ->assertSee('PREDIT-REV-2')
            ->assertSee('PREDIT-REV-PENDING')
            ->assertSee($customer->email)
            ->assertSee('20,000.00')
            ->assertSee('Confirmed revenue');
    }

    public function test_non_admin_cannot_open_revenue_report(): void
    {
        $this->seed();
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->get(route('admin.revenue'))
            ->assertForbidden();
    }

    public function test_mobile_transactions_endpoint_returns_only_the_members_payments(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $other = User::factory()->create();
        $plan = Plan::where('slug', 'pro-yearly')->firstOrFail();

        $this->checkout($user, $plan, 'PREDIT-MOBILE-1', 'completed');
        $this->checkout($other, $plan, 'PREDIT-MOBILE-2', 'completed');

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/mobile/billing/transactions')
            ->assertOk()
            ->assertJsonPath('data.0.reference', 'PREDIT-MOBILE-1')
            ->assertJsonPath('data.0.status', 'completed')
            ->assertJsonPath('data.0.plan', $plan->name)
            ->assertJsonCount(1, 'data');
    }

    private function checkout(User $user, Plan $plan, string $reference, string $status): PaymentCheckout
    {
        return PaymentCheckout::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'gateway' => 'paystack',
            'reference' => $reference,
            'external_id' => 'ext_'.$reference,
            'authorization_url' => 'https://checkout.paystack.com/'.$reference,
            'amount' => $plan->price,
            'currency' => $plan->currency,
            'status' => $status,
            'completed_at' => $status === 'completed' ? now() : null,
        ]);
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
