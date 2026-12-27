<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\Plan;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\Role;
use App\Models\User;
use App\Services\Billing\PlanAccessService;
use App\Services\Billing\SubscriptionService;
use App\Services\Bookmakers\BettingSlipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaidAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_free_users_keep_core_markets_and_premium_markets_are_locked(): void
    {
        $this->seed();
        $user = User::factory()->create(['email_verified_at' => now()]);
        $access = app(PlanAccessService::class);

        $this->assertFalse($access->canAccessMarket('correct_score', $user));
        $this->assertFalse($access->canAccessMarket('htft', $user));
        $this->assertFalse($access->canAccessMarket('over_under_2_5', $user));
        $this->assertFalse($access->canAccessMarket('ht_result', $user));
        $this->assertTrue($access->canAccessMarket('match_result', $user));
        $this->assertTrue($access->canAccessMarket('double_chance', $user));
        $this->assertTrue($access->canAccessMarket('btts', $user));
        $this->assertSame(3, count(config('plans.free_markets')));
        $this->assertSame(3, $access->maxBuilderSelections($user));

        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        app(SubscriptionService::class)->activate($user, $plan);

        $this->assertTrue($access->canAccessMarket('correct_score', $user->fresh()));
        $this->assertSame(20, $access->maxBuilderSelections($user->fresh()));

        $this->actingAs($user)->get('/pricing')
            ->assertOk()
            ->assertSee('Pro Weekly')
            ->assertSee('5,000');
    }

    public function test_admin_has_unlimited_builder_selections(): void
    {
        $this->seed();
        $admin = User::factory()->create([
            'role_id' => Role::where('slug', Role::ADMIN)->value('id'),
            'email_verified_at' => now(),
        ]);
        $access = app(PlanAccessService::class);

        $this->assertGreaterThan(20, $access->maxBuilderSelections($admin));

        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $ids = collect(range(1, 21))->map(function (int $index) use ($market) {
            $fixture = Fixture::factory()->create(['kickoff_at' => now()->addHours($index)]);

            return Prediction::factory()->create([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'outcome_code' => 'home',
                'outcome_label' => 'Home Win',
                'is_recommended' => true,
            ])->id;
        })->all();

        $slip = app(BettingSlipService::class)->create($admin, 'sportybet', $ids);

        $this->assertSame(21, $slip->selections()->count());
    }

    public function test_free_user_cannot_add_a_premium_market_to_the_builder(): void
    {
        $this->seed();
        $user = User::factory()->create(['email_verified_at' => now()]);
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'correct_score')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => '2_1',
            'outcome_label' => '2-1',
            'is_recommended' => true,
        ]);

        $this->actingAs($user)->post(route('builder.add', $prediction))
            ->assertRedirect(route('pricing'));

        $this->assertSame([], session('builder.selections', []));
    }

    public function test_free_user_is_capped_at_three_builder_selections(): void
    {
        $this->seed();
        $user = User::factory()->create(['email_verified_at' => now()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        $predictions = collect(range(1, 4))->map(function (int $index) use ($market) {
            $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDays($index)]);

            return Prediction::factory()->create([
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'outcome_code' => 'home_win',
                'outcome_label' => 'Home Win',
                'is_recommended' => true,
            ]);
        });

        foreach ($predictions->take(3) as $prediction) {
            $this->actingAs($user)->post(route('builder.add', $prediction))->assertRedirect();
        }

        $this->assertCount(3, session('builder.selections', []));

        $this->actingAs($user)->post(route('builder.add', $predictions->last()))
            ->assertRedirect(route('pricing'));

        $this->assertCount(3, session('builder.selections', []));
    }

    public function test_admin_can_grant_a_paid_plan_manually(): void
    {
        $this->seed();
        $member = User::factory()->create(['email' => 'paying@example.test']);
        $admin = User::factory()->create([
            'role_id' => Role::where('slug', Role::ADMIN)->value('id'),
            'email_verified_at' => now(),
        ]);

        $plan = Plan::where('slug', 'pro-monthly')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.subscriptions.grant'), [
            'email' => $member->email,
            'plan_id' => $plan->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $member->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'provider' => 'manual',
        ]);
        $this->assertTrue(app(PlanAccessService::class)->hasPremium($member->fresh()));
    }
}
