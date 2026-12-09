<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Reliability\ReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReconciliationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_reports_issues_without_mutating_records(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $plan = Plan::create([
            'name' => 'Monthly',
            'slug' => 'monthly-dry-run',
            'price' => 100,
            'currency' => 'NGN',
            'billing_period' => 'monthly',
        ]);
        $subscription = Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'provider' => 'manual',
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->subDay(),
        ]);
        $notificationId = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $notificationId,
            'type' => 'test',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => '[]',
            'created_at' => now()->subDays(100),
            'updated_at' => now()->subDays(100),
        ]);

        $report = app(ReconciliationService::class)->reconcile();

        $this->assertSame(1, $report['expired_subscriptions']['found']);
        $this->assertSame(1, $report['stale_notifications']['found']);
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription->id, 'status' => 'active']);
        $this->assertDatabaseHas('notifications', ['id' => $notificationId]);
    }
}
