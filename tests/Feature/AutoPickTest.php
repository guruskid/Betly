<?php

namespace Tests\Feature;

use App\Enums\PredictionConfidence;
use App\Models\Fixture;
use App\Models\MobileAccessToken;
use App\Models\Plan;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\User;
use App\Services\Billing\SubscriptionService;
use App\Services\Prediction\AutoPickService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class AutoPickTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::today()->setTime(12, 0));
    }

    public function test_pro_auto_pick_fills_the_builder_with_the_closest_combination(): void
    {
        $this->seed();
        $user = $this->proUser();
        $date = now()->addDay();

        $this->pick(60, $date->copy()->setTime(14, 0));
        $this->pick(55, $date->copy()->setTime(15, 0));
        $fifty = $this->pick(50, $date->copy()->setTime(16, 0));
        $forty = $this->pick(40, $date->copy()->setTime(17, 0));

        $this->actingAs($user)
            ->post(route('builder.auto-pick'), [
                'target_odds' => 5,
                'date' => 'tomorrow',
            ])
            ->assertRedirect(route('builder.index'))
            ->assertSessionHas('success');

        $this->assertEqualsCanonicalizing(
            [$fifty->id, $forty->id],
            session('builder.selections'),
        );
        $this->assertStringContainsString('5.00', (string) session('success'));
    }

    public function test_free_members_cannot_use_pro_target_odds(): void
    {
        $this->seed();
        $user = User::factory()->create(['email_verified_at' => now()]);
        $this->pick(50, now()->addDay()->setTime(15, 0));

        $this->actingAs($user)
            ->post(route('builder.auto-pick'), [
                'target_odds' => 5,
                'date' => 'tomorrow',
            ])
            ->assertRedirect(route('pricing'))
            ->assertSessionHas('error');

        $this->assertSame([], session('builder.selections', []));
    }

    public function test_free_members_are_capped_at_their_plan_selection_limit(): void
    {
        $this->seed();
        $user = User::factory()->create(['email_verified_at' => now()]);
        $date = now()->addDay();

        foreach ([14, 15, 16, 17] as $hour) {
            $this->pick(80, $date->copy()->setTime($hour, 0));
        }

        $this->actingAs($user)
            ->post(route('builder.auto-pick'), [
                'target_odds' => 2,
                'date' => 'tomorrow',
            ])
            ->assertRedirect(route('builder.index'))
            ->assertSessionHas('warning');

        $this->assertCount(3, session('builder.selections', []));
    }

    public function test_auto_pick_prefers_bookmaker_odds_then_model_fair_odds(): void
    {
        $this->seed();
        $user = $this->proUser();
        $date = now()->addDay()->startOfDay();
        $fixture = Fixture::factory()->create([
            'kickoff_at' => $date->copy()->setTime(18, 0),
            'status' => 'scheduled',
        ]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 60,
            'odds' => 3.0,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        $result = app(AutoPickService::class)->pick($user, 'tomorrow', 2.0);

        $this->assertTrue($result['reached']);
        $this->assertSame($prediction->id, $result['selections']->first()['prediction']->id);
        $this->assertSame('bookmaker', $result['selections']->first()['odds_source']);
        $this->assertSame(3.0, $result['combined_odds']);

        $prediction->update(['odds' => null]);
        $result = app(AutoPickService::class)->pick($user, 'tomorrow', 1.5);

        $this->assertSame('model', $result['selections']->first()['odds_source']);
        $this->assertSame(1.67, $result['combined_odds']);
    }

    public function test_auto_pick_keeps_bookmaker_listed_fixtures_after_odds_sync_misses_coverage(): void
    {
        $this->seed();
        $user = $this->proUser();
        $date = now()->addDay();
        $fixture = Fixture::factory()->create([
            'kickoff_at' => $date->copy()->setTime(15, 0),
            'status' => 'scheduled',
            'sport' => 'ice_hockey',
            'provider_id' => 'sportybet:ice_hockey:73708872',
            'external_payload' => [
                'source' => 'sportybet',
                'event_id' => 'sr:match:73708872',
                'odds_attempted_at' => now()->toIso8601String(),
            ],
        ]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 50,
            'odds' => null,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);

        $result = app(AutoPickService::class)->pick($user, 'tomorrow', 2.0);

        $this->assertTrue($result['reached']);
        $this->assertSame($prediction->id, $result['selections']->first()['prediction']->id);
    }

    public function test_auto_pick_uses_one_higher_odds_market_per_fixture_to_reach_target(): void
    {
        $this->seed();
        $user = $this->proUser();
        $date = now()->addDay();
        $matchResult = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $totals = PredictionMarket::where('code', 'over_under_2_5')->firstOrFail();

        foreach ([14, 15] as $hour) {
            $fixture = Fixture::factory()->create([
                'kickoff_at' => $date->copy()->setTime($hour, 0),
                'status' => 'scheduled',
            ]);

            foreach ([
                [$matchResult, 'home', 'Home Win', 80],
                [$totals, 'over_2_5', 'Over 2.5 Goals', 40],
            ] as [$market, $outcomeCode, $outcomeLabel, $probability]) {
                Prediction::factory()->create([
                    'fixture_id' => $fixture->id,
                    'prediction_market_id' => $market->id,
                    'outcome_code' => $outcomeCode,
                    'outcome_label' => $outcomeLabel,
                    'probability' => $probability,
                    'odds' => null,
                    'confidence' => PredictionConfidence::High,
                    'is_recommended' => true,
                ]);
            }
        }

        $result = app(AutoPickService::class)->pick($user, 'tomorrow', 6.0);

        $this->assertTrue($result['reached']);
        $this->assertCount(2, $result['selections']);
        $this->assertCount(2, $result['selections']->pluck('fixture.id')->unique());
        $this->assertSame(6.25, $result['combined_odds']);
    }

    public function test_weekend_picks_span_saturday_and_sunday_only(): void
    {
        $this->seed();
        $this->travelTo(Carbon::parse('2026-12-25 12:00:00')); // Friday
        $user = $this->proUser();

        $saturday = $this->pick(50, Carbon::parse('2026-12-26 15:00:00'));
        $sunday = $this->pick(40, Carbon::parse('2026-12-27 15:00:00'));
        $monday = $this->pick(20, Carbon::parse('2026-12-28 15:00:00'));

        $this->actingAs($user)
            ->post(route('builder.auto-pick'), [
                'target_odds' => 5,
                'date' => 'weekend',
            ])
            ->assertRedirect(route('builder.index'))
            ->assertSessionHas('success');

        $ids = session('builder.selections');

        $this->assertEqualsCanonicalizing([$saturday->id, $sunday->id], $ids);
        $this->assertNotContains($monday->id, $ids);
        $this->assertStringContainsString('this weekend', (string) session('success'));
    }

    public function test_builder_page_shows_auto_pick_controls_and_locks_pro_targets(): void
    {
        $this->seed();

        $this->get(route('builder.index'))
            ->assertOk()
            ->assertSee('Auto-pick my slip')
            ->assertSee('Target total odds')
            ->assertSee('2.00 odds')
            ->assertSee('5.00 odds — Pro')
            ->assertSee('Today')
            ->assertSee('Tomorrow')
            ->assertSee('Weekend')
            ->assertSee(route('builder.auto-pick'), false);

        $this->actingAs($this->proUser())
            ->get(route('builder.index'))
            ->assertOk()
            ->assertSee('5.00 odds')
            ->assertSee('20.00 odds')
            ->assertDontSee('5.00 odds — Pro');
    }

    public function test_mobile_auto_pick_endpoint_returns_selectable_fixtures(): void
    {
        $this->seed();
        $user = $this->proUser();
        $date = now()->addDay();
        $prediction = $this->pick(50, $date->copy()->setTime(15, 0));

        $this->withToken($this->tokenFor($user))
            ->postJson('/api/v1/mobile/auto-pick', [
                'target_odds' => 2,
                'date' => 'tomorrow',
            ])
            ->assertOk()
            ->assertJsonPath('data.reached', true)
            ->assertJsonPath('data.combined_odds', 2)
            ->assertJsonPath('data.max_selections', 20)
            ->assertJsonPath('data.selections.0.prediction_id', $prediction->id)
            ->assertJsonPath('data.selections.0.effective_odds', 2)
            ->assertJsonPath('data.selections.0.odds_source', 'model')
            ->assertJsonStructure([
                'data' => [
                    'date',
                    'date_label',
                    'target_odds',
                    'combined_odds',
                    'combined_probability',
                    'reached',
                    'max_selections',
                    'message',
                    'selections' => [[
                        'prediction_id',
                        'fixture_id',
                        'effective_odds',
                        'odds_source',
                        'prediction' => ['id', 'outcome_label', 'probability'],
                        'fixture' => ['id', 'home_team', 'away_team', 'kickoff_at'],
                    ]],
                ],
            ]);
    }

    public function test_mobile_auto_pick_gates_pro_target_odds_and_guests_are_capped(): void
    {
        $this->seed();
        $free = User::factory()->create();
        $date = now()->addDay();

        $this->pick(50, $date->copy()->setTime(15, 0));

        $this->withToken($this->tokenFor($free))
            ->postJson('/api/v1/mobile/auto-pick', [
                'target_odds' => 5,
                'date' => 'tomorrow',
            ])
            ->assertForbidden()
            ->assertJsonPath('error', 'auto_pick_pro_required')
            ->assertJsonPath('upgrade', true);

        $this->postJson('/api/v1/mobile/auto-pick', [
            'target_odds' => 2,
            'date' => 'tomorrow',
        ])
            ->assertOk()
            ->assertJsonPath('data.max_selections', 3);
    }

    private function pick(float $probability, Carbon $kickoff, ?float $odds = null): Prediction
    {
        $fixture = Fixture::factory()->create([
            'kickoff_at' => $kickoff,
            'status' => 'scheduled',
        ]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        return Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => $probability,
            'odds' => $odds,
            'confidence' => PredictionConfidence::High,
            'is_recommended' => true,
        ]);
    }

    private function proUser(): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        return $user->fresh();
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
