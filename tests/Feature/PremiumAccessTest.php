<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\Plan;
use App\Models\Prediction;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Models\SavedPrediction;
use App\Models\Subscription;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PremiumAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_free_users_never_receive_premium_prediction_values(): void
    {
        $this->seed();

        $user = User::factory()->create();
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addHours(2)]);
        $premium = $this->premiumPrediction($fixture);

        $this->actingAs($user);

        $this->get('/?date=all')
            ->assertOk()
            ->assertDontSee($premium->outcome_label)
            ->assertDontSee('77.0%');

        $this->get(route('predictions.index'))
            ->assertOk()
            ->assertDontSee($premium->outcome_label)
            ->assertSee('Premium pick available');

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertDontSee($premium->outcome_label)
            ->assertDontSee('77.0%');
    }

    public function test_pro_users_can_see_premium_prediction_values(): void
    {
        $this->seed();

        $user = $this->proUser();
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addHours(2)]);
        $premium = $this->premiumPrediction($fixture);

        $this->actingAs($user);

        $this->get(route('predictions.show', $fixture))
            ->assertOk()
            ->assertSee($premium->outcome_label)
            ->assertSee('77.0%');
    }

    public function test_builder_only_offers_accessible_markets_to_free_users(): void
    {
        $this->seed();

        $user = User::factory()->create();
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addHours(2)]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $free = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_label' => 'Free Home Pick',
        ]);
        $premium = $this->premiumPrediction($fixture);

        $this->actingAs($user)
            ->get(route('builder.index'))
            ->assertOk()
            ->assertSee($free->outcome_label)
            ->assertDontSee($premium->outcome_label)
            ->assertDontSee('Total Goals 2.5');
    }

    public function test_saved_premium_picks_disappear_after_downgrade(): void
    {
        $this->seed();

        $user = User::factory()->create();
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addHours(2)]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $free = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_label' => 'Saved Free Pick',
        ]);
        $premium = $this->premiumPrediction($fixture);

        SavedPrediction::query()->create(['user_id' => $user->id, 'prediction_id' => $free->id]);
        SavedPrediction::query()->create(['user_id' => $user->id, 'prediction_id' => $premium->id]);

        $this->actingAs($user)
            ->get(route('dashboard.saved'))
            ->assertOk()
            ->assertSee($free->outcome_label)
            ->assertDontSee($premium->outcome_label);
    }

    public function test_public_results_hide_premium_markets_from_free_users(): void
    {
        $this->seed();

        $this->historyRow('Free Result Match', 'Match Result');
        $this->historyRow('Premium Result Match', 'Total Goals 2.5');

        $this->get(route('results.index'))
            ->assertOk()
            ->assertSee('Free Result Match')
            ->assertDontSee('Premium Result Match');

        $this->actingAs($this->proUser())
            ->get(route('results.index'))
            ->assertOk()
            ->assertSee('Free Result Match')
            ->assertSee('Premium Result Match');
    }

    public function test_daily_digest_omits_premium_predictions_for_free_users(): void
    {
        $this->seed();

        $user = User::factory()->create();
        $user->notificationPreferences()->create([
            'email_digest' => true,
            'digest_hour' => (int) now()->format('G'),
        ]);
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addHours(3)]);
        $this->premiumPrediction($fixture);

        $user->follows()->create([
            'followable_type' => Team::class,
            'followable_id' => $fixture->home_team_id,
        ]);

        $this->artisan('notifications:send-daily-prediction-digest --force')
            ->assertExitCode(0);

        $this->assertSame(0, $user->notifications()->count());
    }

    public function test_mobile_inbox_hides_notifications_for_premium_predictions(): void
    {
        $this->seed();

        $user = User::factory()->create();
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addHours(2)]);
        $premium = $this->premiumPrediction($fixture);

        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'App\Notifications\PredictionPublishedNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => json_encode([
                'type' => 'prediction_published',
                'prediction_id' => $premium->id,
                'outcome' => $premium->outcome_label,
                'probability' => 77,
            ]),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $token = 'predit_'.Str::random(40);
        $user->mobileAccessTokens()->create([
            'token_hash' => hash('sha256', $token),
            'name' => 'Test device',
            'expires_at' => now()->addDay(),
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/mobile/notifications')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.unread_count', 0);
    }

    public function test_inactive_plans_cannot_start_a_checkout(): void
    {
        $this->seed();

        $user = User::factory()->create();
        $plan = Plan::where('slug', 'pro-weekly')->firstOrFail();
        $plan->update(['is_active' => false]);

        $this->actingAs($user)
            ->post(route('billing.checkout', $plan))
            ->assertRedirect(route('pricing'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('payment_checkouts', 0);
    }

    private function premiumPrediction(Fixture $fixture): Prediction
    {
        $market = PredictionMarket::where('code', 'over_under_2_5')->firstOrFail();

        return Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'over',
            'outcome_label' => 'Premium Over 2.5 Goals',
            'probability' => 77,
            'is_recommended' => true,
        ]);
    }

    private function proUser(): User
    {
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

        return $user;
    }

    private function historyRow(string $fixtureLabel, string $marketName): PredictionHistory
    {
        return PredictionHistory::query()->create([
            'fixture_label' => $fixtureLabel,
            'market_name' => $marketName,
            'market_category' => 'result',
            'outcome_label' => 'Home Win',
            'probability' => 60,
            'confidence' => 'medium',
            'status' => 'won',
            'is_backtest' => true,
            'is_primary' => true,
            'kickoff_at' => now()->subDay(),
            'settled_at' => now()->subDay(),
            'snapshot' => [],
        ]);
    }
}
