<?php

namespace Tests\Feature;

use App\Enums\BettingSlipStatus;
use App\Enums\BookingCodeStatus;
use App\Enums\FixtureStatus;
use App\Enums\PredictionStatus;
use App\Models\BettingSlip;
use App\Models\Fixture;
use App\Models\MobileAccessToken;
use App\Models\Plan;
use App\Models\Prediction;
use App\Models\PredictionAnalysis;
use App\Models\PredictionHistory;
use App\Models\PredictionMarket;
use App\Models\PredictionResult;
use App\Models\User;
use App\Services\Billing\SubscriptionService;
use App\Services\TwoFactorAuthenticationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_bootstrap_has_the_mobile_contract_and_does_not_expose_premium_predictions(): void
    {
        $this->seed();
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $freeMarket = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $premiumMarket = PredictionMarket::where('code', 'correct_score')->firstOrFail();

        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $freeMarket->id,
            'outcome_label' => 'Home Win',
        ]);
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $premiumMarket->id,
            'outcome_label' => '2-1',
        ]);
        $historyFixture = Fixture::factory()->create([
            'kickoff_at' => now()->subDay(),
            'status' => FixtureStatus::Finished,
        ]);
        PredictionHistory::create([
            'fixture_id' => $historyFixture->id,
            'league_id' => $historyFixture->league_id,
            'fixture_label' => $historyFixture->fixtureLabel(),
            'league_name' => $historyFixture->league->name,
            'market_name' => $freeMarket->name,
            'market_category' => $freeMarket->category,
            'outcome_label' => 'Home Win',
            'probability' => 72,
            'confidence' => 'high',
            'status' => 'won',
            'is_primary' => true,
            'kickoff_at' => $historyFixture->kickoff_at,
            'settled_at' => now(),
            'snapshot' => ['market_code' => $freeMarket->code],
        ]);
        PredictionHistory::create([
            'fixture_id' => $historyFixture->id,
            'league_id' => $historyFixture->league_id,
            'fixture_label' => $historyFixture->fixtureLabel(),
            'league_name' => $historyFixture->league->name,
            'market_name' => $premiumMarket->name,
            'market_category' => $premiumMarket->category,
            'outcome_label' => '2-1',
            'probability' => 21,
            'confidence' => 'low',
            'status' => 'lost',
            'kickoff_at' => $historyFixture->kickoff_at,
            'settled_at' => now()->subDay(),
            'snapshot' => ['market_code' => $premiumMarket->code],
        ]);

        $response = $this->getJson('/api/v1/mobile/bootstrap');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'fixtures' => [[
                        'id',
                        'league' => ['name', 'short_name', 'country'],
                        'home_team' => ['name', 'short_name', 'form'],
                        'away_team' => ['name', 'short_name', 'form'],
                        'kickoff_at',
                        'status',
                        'venue',
                        'round',
                        'scores',
                        'predictions' => [[
                            'id',
                            'fixture_id',
                            'market_code',
                            'market_name',
                            'category',
                            'outcome_label',
                            'probability',
                            'confidence',
                            'recommended',
                            'explanation',
                        ]],
                    ]],
                    'leagues' => [[
                        'id',
                        'name',
                        'short_name',
                        'country',
                        'matches_count',
                    ]],
                    'markets' => [[
                        'code',
                        'name',
                        'category',
                    ]],
                    'history',
                    'stats' => [
                        'accuracy',
                        'settled',
                        'pending',
                        'average_probability',
                        'current_streak',
                        'weekly_accuracy',
                    ],
                    'model' => ['version', 'data_mode'],
                    'server_time',
                ],
            ])
            ->assertJsonPath('data.fixtures.0.predictions.0.outcome_label', 'Home Win')
            ->assertJsonCount(1, 'data.fixtures.0.predictions')
            ->assertJsonCount(1, 'data.history')
            ->assertJsonPath('data.history.0.outcome_label', 'Home Win')
            ->assertJsonPath('data.stats.accuracy', 50)
            ->assertJsonPath('data.stats.current_streak', 1)
            ->assertJsonMissing(['outcome_label' => '2-1']);
    }

    public function test_mobile_bootstrap_exposes_enabled_sports_and_fixture_sport(): void
    {
        $this->seed();
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_label' => 'Home Win',
        ]);

        $this->getJson('/api/v1/mobile/bootstrap')
            ->assertOk()
            ->assertJsonPath('data.sports.0.key', 'football')
            ->assertJsonPath('data.sports.0.label', 'Football')
            ->assertJsonPath('data.fixtures.0.sport', 'football')
            ->assertJsonPath('data.fixtures.0.league.sport', 'football');
    }

    public function test_mobile_history_returns_settled_records_only(): void
    {
        $this->seed();
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->subDay()]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        foreach ([['won', 'Settled Home Win'], ['pending', 'Pending Home Win']] as [$status, $outcome]) {
            PredictionHistory::create([
                'fixture_id' => $fixture->id,
                'league_id' => $fixture->league_id,
                'fixture_label' => $outcome,
                'league_name' => $fixture->league->name,
                'market_name' => $market->name,
                'market_category' => $market->category,
                'outcome_label' => $outcome,
                'probability' => 60,
                'confidence' => 'medium',
                'status' => $status,
                'is_primary' => $status === 'won',
                'kickoff_at' => $fixture->kickoff_at,
                'settled_at' => $status === 'won' ? now() : null,
                'snapshot' => ['market_code' => $market->code],
            ]);
        }

        PredictionHistory::create([
            'fixture_id' => Fixture::factory()->create(['kickoff_at' => now()->addDay()])->id,
            'league_id' => $fixture->league_id,
            'fixture_label' => 'Future Postponed Match',
            'league_name' => $fixture->league->name,
            'market_name' => $market->name,
            'market_category' => $market->category,
            'outcome_label' => 'Future Void',
            'probability' => 60,
            'confidence' => 'medium',
            'status' => 'void',
            'is_primary' => true,
            'kickoff_at' => now()->addDay(),
            'settled_at' => now(),
            'snapshot' => ['market_code' => $market->code],
        ]);

        $this->getJson('/api/v1/mobile/history')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.outcome_label', 'Settled Home Win')
            ->assertJsonPath('data.0.status', 'won');
    }

    public function test_mobile_fixture_detail_exposes_settled_results_and_favourite_recommendations(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'status' => FixtureStatus::Finished,
            'kickoff_at' => now()->subDay(),
            'home_score' => 2,
            'away_score' => 1,
            'ht_home_score' => 1,
            'ht_away_score' => 0,
        ]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        $favourite = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 70,
            'is_recommended' => false,
        ]);
        $longshot = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'away',
            'outcome_label' => 'Away Win',
            'probability' => 20,
            'is_recommended' => true,
        ]);

        PredictionResult::query()->create([
            'prediction_id' => $favourite->id,
            'status' => 'won',
            'actual_outcome' => 'Home Win',
            'home_score' => 2,
            'away_score' => 1,
            'resolved_at' => now(),
        ]);
        PredictionResult::query()->create([
            'prediction_id' => $longshot->id,
            'status' => 'lost',
            'actual_outcome' => 'Home Win',
            'home_score' => 2,
            'away_score' => 1,
            'resolved_at' => now(),
        ]);

        PredictionHistory::query()->create([
            'prediction_id' => $favourite->id,
            'fixture_id' => $fixture->id,
            'league_id' => $fixture->league_id,
            'fixture_label' => $fixture->fixtureLabel(),
            'league_name' => $fixture->league->name,
            'market_name' => $market->name,
            'market_category' => $market->category,
            'outcome_label' => 'Home Win',
            'probability' => 70,
            'confidence' => 'high',
            'status' => 'won',
            'is_backtest' => false,
            'is_primary' => true,
            'kickoff_at' => $fixture->kickoff_at,
            'settled_at' => now(),
            'snapshot' => [
                'market_code' => $market->code,
                'actual_outcome' => 'Home Win',
                'score' => ['home' => 2, 'away' => 1],
                'half_time' => ['home' => 1, 'away' => 0],
            ],
        ]);

        $predictions = collect(
            $this->getJson('/api/v1/mobile/fixtures/'.$fixture->id)
                ->assertOk()
                ->json('data.predictions'),
        )->keyBy('outcome_label');

        $this->assertTrue($predictions['Home Win']['recommended']);
        $this->assertTrue($predictions['Home Win']['is_best']);
        $this->assertSame('won', $predictions['Home Win']['result_status']);
        $this->assertSame('Home Win', $predictions['Home Win']['actual_outcome']);
        $this->assertFalse($predictions['Away Win']['recommended']);
        $this->assertFalse($predictions['Away Win']['is_best']);
        $this->assertSame('lost', $predictions['Away Win']['result_status']);

        $this->getJson('/api/v1/mobile/history')
            ->assertOk()
            ->assertJsonPath('data.0.fixture_id', $fixture->id)
            ->assertJsonPath('data.0.actual_outcome', 'Home Win')
            ->assertJsonPath('data.0.score.home', 2)
            ->assertJsonPath('data.0.score.away', 1)
            ->assertJsonPath('data.0.score.halftime_home', 1)
            ->assertJsonPath('data.0.score.halftime_away', 0);
    }

    public function test_bearer_login_profile_and_logout_are_secure(): void
    {
        $user = User::factory()->create([
            'email' => 'mobile@example.test',
            'password' => 'Password123',
        ]);

        $login = $this->postJson('/api/v1/mobile/auth/login', [
            'email' => $user->email,
            'password' => 'Password123',
            'device_name' => 'Test Phone',
        ])->assertOk()
            ->assertJsonStructure([
                'token_type',
                'access_token',
                'expires_at',
                'user' => ['id', 'name', 'email'],
            ]);

        $token = $login->json('access_token');

        $this->assertNotSame('Password123', $token);
        $this->assertDatabaseMissing('mobile_access_tokens', ['token_hash' => $token]);
        $this->assertDatabaseHas('mobile_access_tokens', [
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'name' => 'Test Phone',
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/mobile/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);

        $this->withToken($token)
            ->postJson('/api/v1/mobile/auth/logout')
            ->assertOk();

        $this->assertDatabaseMissing('mobile_access_tokens', [
            'token_hash' => hash('sha256', $token),
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/mobile/auth/me')
            ->assertUnauthorized();
    }

    public function test_second_mobile_login_revokes_the_first_device_with_a_clear_message(): void
    {
        $user = User::factory()->create([
            'email' => 'single-device@example.test',
            'password' => 'Password123',
        ]);

        $first = $this->postJson('/api/v1/mobile/auth/login', [
            'email' => $user->email,
            'password' => 'Password123',
            'device_name' => 'First Phone',
        ])->assertOk()->json('access_token');

        $second = $this->postJson('/api/v1/mobile/auth/login', [
            'email' => $user->email,
            'password' => 'Password123',
            'device_name' => 'Second Phone',
        ])->assertOk()->json('access_token');

        $this->withToken($first)
            ->getJson('/api/v1/mobile/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error', 'session_revoked')
            ->assertJsonPath('reason', 'new_login');

        $this->withToken($second)
            ->getJson('/api/v1/mobile/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);

        $this->assertDatabaseHas('mobile_access_tokens', [
            'token_hash' => hash('sha256', $first),
            'revoked_reason' => 'new_login',
        ]);
    }

    public function test_mobile_user_can_update_profile_and_password_and_soft_delete_account(): void
    {
        $user = User::factory()->create([
            'email' => 'settings@example.test',
            'username' => 'old_name',
            'password' => 'Password123',
        ]);
        $token = $this->tokenFor($user);

        $this->withToken($token)
            ->patchJson('/api/v1/mobile/auth/me', [
                'name' => 'Updated Member',
                'username' => 'updated_name',
                'email' => 'updated@example.test',
                'timezone' => 'Africa/Lagos',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated Member')
            ->assertJsonPath('data.username', 'updated_name');

        $this->withToken($token)
            ->putJson('/api/v1/mobile/auth/password', [
                'current_password' => 'Password123',
                'password' => 'NewPassword123',
                'password_confirmation' => 'NewPassword123',
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('NewPassword123', $user->fresh()->password));

        $this->withToken($token)
            ->deleteJson('/api/v1/mobile/auth/account', [
                'current_password' => 'NewPassword123',
                'confirmation' => 'DELETE',
            ])
            ->assertOk();

        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'status' => 'inactive',
        ]);
        $this->assertDatabaseMissing('mobile_access_tokens', [
            'user_id' => $user->id,
        ]);
        $this->withToken($token)
            ->getJson('/api/v1/mobile/auth/me')
            ->assertUnauthorized();
    }

    public function test_mobile_auth_rejects_missing_and_invalid_bearer_tokens(): void
    {
        $this->getJson('/api/v1/mobile/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');

        $this->withToken('not-a-real-token')
            ->getJson('/api/v1/mobile/auth/me')
            ->assertUnauthorized();
    }

    public function test_two_factor_login_uses_a_short_lived_challenge(): void
    {
        $user = User::factory()->create([
            'email' => 'secure@example.test',
            'password' => 'Password123',
        ]);
        $user->forceFill([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ])->save();

        $login = $this->postJson('/api/v1/mobile/auth/login', [
            'email' => $user->email,
            'password' => 'Password123',
        ])->assertAccepted()
            ->assertJson([
                'two_factor_required' => true,
            ]);

        $challengeId = $login->json('challenge_id');

        $this->assertDatabaseHas('mobile_auth_challenges', [
            'user_id' => $user->id,
            'challenge_hash' => hash('sha256', $challengeId),
        ]);
        $this->assertDatabaseMissing('mobile_access_tokens', ['user_id' => $user->id]);

        $this->mock(
            TwoFactorAuthenticationService::class,
            fn (MockInterface $mock) => $mock
                ->shouldReceive('verifyCode')->once()->andReturnTrue(),
        );

        $this->postJson('/api/v1/mobile/auth/two-factor', [
            'challenge_id' => $challengeId,
            'code' => '123456',
        ])->assertOk()
            ->assertJsonStructure(['access_token']);

        $this->assertDatabaseMissing('mobile_auth_challenges', [
            'challenge_hash' => hash('sha256', $challengeId),
        ]);
    }

    public function test_notifications_are_owned_and_can_be_marked_read(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $token = $this->tokenFor($owner);
        $notificationId = (string) Str::uuid();
        $otherNotificationId = (string) Str::uuid();

        DB::table('notifications')->insert([
            [
                'id' => $notificationId,
                'type' => 'test',
                'notifiable_type' => User::class,
                'notifiable_id' => $owner->id,
                'data' => json_encode(['title' => 'Owner notice'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $otherNotificationId,
                'type' => 'test',
                'notifiable_type' => User::class,
                'notifiable_id' => $other->id,
                'data' => json_encode(['title' => 'Private notice'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/mobile/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $notificationId);

        $this->withToken($token)
            ->patchJson("/api/v1/mobile/notifications/{$otherNotificationId}/read")
            ->assertNotFound();

        $this->withToken($token)
            ->patchJson("/api/v1/mobile/notifications/{$notificationId}/read")
            ->assertOk();

        $this->assertNotNull(DB::table('notifications')->where('id', $notificationId)->value('read_at'));
    }

    public function test_authenticated_premium_user_receives_premium_fixture_markets(): void
    {
        $this->seed();
        $fixture = Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        $premium = PredictionMarket::where('code', 'over_under_2_5')->firstOrFail();
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $premium->id,
            'outcome_code' => 'over_2_5',
            'outcome_label' => 'Over 2.5 Goals',
        ]);
        $user = User::factory()->create();
        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        $this->withToken($this->tokenFor($user))
            ->getJson("/api/v1/mobile/fixtures/{$fixture->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.predictions')
            ->assertJsonPath('data.predictions.0.outcome_label', 'Over 2.5 Goals');
    }

    public function test_fixtures_feed_skips_scheduled_rows_whose_kickoff_has_passed(): void
    {
        $this->seed();

        // Provider syncs leave started rows behind with a scheduled status.
        // They used to fill the limit and leave the app with no addable games.
        $stale = Fixture::factory()->create([
            'kickoff_at' => now()->subHour(),
            'status' => FixtureStatus::Scheduled,
        ]);
        $upcoming = Fixture::factory()->create([
            'kickoff_at' => now()->addHours(2),
            'status' => FixtureStatus::Scheduled,
        ]);
        $this->reliablePrediction($upcoming);

        $live = Fixture::factory()->create([
            'kickoff_at' => now()->subMinutes(30),
            'status' => FixtureStatus::Live,
            'minute' => 30,
        ]);

        $ids = collect($this->getJson('/api/v1/mobile/fixtures')->assertOk()->json('data'))
            ->pluck('id')
            ->all();

        $this->assertContains($upcoming->id, $ids);
        $this->assertNotContains($stale->id, $ids);
        // Started matches belong on the live board, never the prediction feed.
        $this->assertNotContains($live->id, $ids);
    }

    public function test_bootstrap_carries_both_upcoming_predictions_and_live_matches(): void
    {
        $this->seed();

        $upcoming = Fixture::factory()->create([
            'kickoff_at' => now()->addHours(2),
            'status' => FixtureStatus::Scheduled,
        ]);
        $this->reliablePrediction($upcoming);

        $live = Fixture::factory()->create([
            'kickoff_at' => now()->subMinutes(40),
            'status' => FixtureStatus::Live,
            'minute' => 55,
            'home_score' => 1,
            'away_score' => 0,
        ]);
        $this->reliablePrediction($live);

        $fixtures = collect(
            $this->getJson('/api/v1/mobile/bootstrap')
                ->assertOk()
                ->json('data.fixtures')
        )->keyBy('id');

        $this->assertTrue($fixtures->has($upcoming->id));
        $this->assertTrue($fixtures->has($live->id));
        $this->assertSame('scheduled', $fixtures[$upcoming->id]['status']);
        $this->assertSame('live', $fixtures[$live->id]['status']);
    }

    public function test_live_feed_returns_only_matches_in_play(): void
    {
        $this->seed();

        $live = Fixture::factory()->create([
            'kickoff_at' => now()->subHour(),
            'status' => FixtureStatus::Live,
            'minute' => 63,
        ]);
        $this->reliablePrediction($live);

        $halftime = Fixture::factory()->create([
            'kickoff_at' => now()->subMinutes(50),
            'status' => FixtureStatus::Halftime,
        ]);
        $this->reliablePrediction($halftime);

        $unpredicted = Fixture::factory()->create([
            'kickoff_at' => now()->subMinutes(20),
            'status' => FixtureStatus::Live,
            'minute' => 22,
        ]);

        Fixture::factory()->create(['kickoff_at' => now()->addDay()]);
        Fixture::factory()->finished();

        $response = $this->getJson('/api/v1/mobile/fixtures/live')->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains($live->id, $ids);
        $this->assertContains($halftime->id, $ids);
        $this->assertNotContains($unpredicted->id, $ids);
        $this->assertCount(2, $ids);
    }

    public function test_mobile_feeds_hide_matches_without_reliable_data(): void
    {
        $this->seed();

        $solid = Fixture::factory()->create([
            'kickoff_at' => now()->addHours(2),
            'status' => FixtureStatus::Scheduled,
        ]);
        $this->reliablePrediction($solid);

        $thin = Fixture::factory()->create([
            'kickoff_at' => now()->addHours(3),
            'status' => FixtureStatus::Scheduled,
        ]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        Prediction::factory()->create([
            'fixture_id' => $thin->id,
            'prediction_market_id' => $market->id,
            'data_quality' => 0.15,
            'is_recommended' => true,
        ]);

        $ids = collect($this->getJson('/api/v1/mobile/fixtures')->assertOk()->json('data'))
            ->pluck('id')
            ->all();

        $this->assertContains($solid->id, $ids);
        $this->assertNotContains($thin->id, $ids);
    }

    public function test_mobile_fixture_payload_carries_the_ai_review_and_flag(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'status' => FixtureStatus::Scheduled,
        ]);
        $this->reliablePrediction($fixture);

        PredictionAnalysis::create([
            'fixture_id' => $fixture->id,
            'status' => PredictionAnalysis::STATUS_COMPLETED,
            'source' => 'qwen',
            'model_name' => 'qwen3:4b',
            'input_hash' => 'test',
            'data_quality' => 'limited',
            'summary' => 'The model leans toward both teams scoring.',
            'payload' => [
                'analysis' => [
                    'fixture_id' => $fixture->id,
                    'summary' => 'The model leans toward both teams scoring.',
                    'team_analysis' => ['home' => 'Strong at home.', 'away' => 'Scores away.'],
                    'market_analysis' => [[
                        'market_code' => 'btts',
                        'market_name' => 'Both Teams To Score',
                        'assessment' => 'Both sides create chances.',
                        'confidence_note' => '',
                    ]],
                    'model_agreement' => 'Models agree.',
                    'model_disagreement' => [],
                    'data_quality' => ['status' => 'limited', 'missing_information' => ['Line-ups']],
                    'risks' => [],
                    'recommended_review' => false,
                    'explanation' => 'Based on supplied evidence.',
                ],
                'evidence' => [],
                'llm' => ['error_code' => null],
            ],
            'completed_at' => now(),
        ]);

        $list = collect($this->getJson('/api/v1/mobile/fixtures')->assertOk()->json('data'))
            ->firstWhere('id', $fixture->id);
        $this->assertTrue($list['has_analysis']);

        $this->getJson("/api/v1/mobile/fixtures/{$fixture->id}")
            ->assertOk()
            ->assertJsonPath('data.has_analysis', true)
            ->assertJsonPath('data.analysis.source', 'qwen')
            ->assertJsonPath('data.analysis.analysis.summary', 'The model leans toward both teams scoring.');
    }

    private function reliablePrediction(Fixture $fixture): Prediction
    {
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();

        return Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'data_quality' => 0.9,
            'is_recommended' => true,
        ]);
    }

    public function test_mobile_unbookable_market_is_hidden_and_never_becomes_best_pick(): void
    {
        $this->seed();

        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'status' => FixtureStatus::Scheduled,
        ]);
        $matchResult = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $unbookable = PredictionMarket::where('code', 'set_winner')->firstOrFail();

        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $matchResult->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 58,
            'data_quality' => 0.9,
            'is_recommended' => true,
        ]);
        Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $unbookable->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home',
            'probability' => 95,
            'data_quality' => 0.9,
            'is_recommended' => true,
        ]);

        $proUser = User::factory()->create();
        app(SubscriptionService::class)->activate(
            $proUser,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );

        $predictions = collect(
            $this->withToken($this->tokenFor($proUser))
                ->getJson("/api/v1/mobile/fixtures/{$fixture->id}")
                ->assertOk()
                ->json('data.predictions'),
        )->keyBy('outcome_label');

        $this->assertTrue($predictions['Home Win']['recommended']);
        $this->assertTrue($predictions['Home Win']['is_best']);
        $this->assertTrue($predictions['Home Win']['direct_bookable']);

        $this->assertArrayNotHasKey('Home', $predictions->all());
    }

    public function test_saved_prediction_can_be_toggled_and_listed(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'prediction_market_id' => $market->id,
            'fixture_id' => Fixture::factory()->create(['kickoff_at' => now()->addDay()])->id,
        ]);
        $token = $this->tokenFor($user);

        $this->withToken($token)
            ->postJson("/api/v1/mobile/saved-predictions/{$prediction->id}/toggle")
            ->assertCreated()
            ->assertJsonPath('data.saved', true);

        $this->withToken($token)
            ->getJson('/api/v1/mobile/saved-predictions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.prediction.id', $prediction->id);

        $this->withToken($token)
            ->postJson("/api/v1/mobile/saved-predictions/{$prediction->id}/toggle")
            ->assertOk()
            ->assertJsonPath('data.saved', false);

        $this->assertDatabaseMissing('saved_predictions', [
            'user_id' => $user->id,
            'prediction_id' => $prediction->id,
        ]);
    }

    public function test_analyzer_reports_unsupported_codes_without_fabricating_data(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'analyzer_trial_started_at' => now(),
        ]);
        $token = $this->tokenFor($user);

        $this->withToken($token)
            ->postJson('/api/v1/mobile/analyzer', ['code' => 'UNKNOWN-CODE'])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'analyzer_not_configured_or_unsupported')
            ->assertJsonMissingPath('data.legs');

        $this->withToken($token)
            ->postJson('/api/v1/mobile/analyzer', [
                'code' => 'UNKNOWN-CODE',
                'bookmaker' => 'not-configured',
            ])->assertUnprocessable()
            ->assertJsonValidationErrors('bookmaker');
    }

    public function test_mobile_can_list_bookmakers_and_create_a_slip(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDay(),
            'status' => 'scheduled',
        ]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_label' => 'Home Win',
            'probability' => 64,
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/mobile/bookmakers')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'bet9ja'])
            ->assertJsonFragment(['slug' => 'betking'])
            ->assertJsonFragment(['slug' => 'sportybet']);

        $response = $this->withToken($token)
            ->postJson('/api/v1/mobile/slips', [
                'bookmaker' => 'bet9ja',
                'prediction_ids' => [$prediction->id],
                'stake' => 3500,
            ])
            ->assertCreated()
            ->assertJsonPath('data.selections_count', 1)
            ->assertJsonPath('data.stake', 3500)
            ->assertJsonPath('data.code_status', 'manual')
            ->assertJsonStructure([
                'data' => [
                    'share_token',
                    'share_url',
                    'bookmaker' => ['name', 'slug'],
                    'combined_probability',
                    'selections' => [['fixture', 'market', 'outcome']],
                    'code_label',
                    'code_message',
                    'manual_instructions',
                ],
            ]);

        $shareToken = $response->json('data.share_token');

        $this->withToken($token)
            ->getJson('/api/v1/mobile/slips/'.$shareToken)
            ->assertOk()
            ->assertJsonPath('data.share_token', $shareToken);
    }

    public function test_mobile_slips_include_results_and_support_celebrate_keep_and_delete(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        $fixture = Fixture::factory()->create([
            'status' => FixtureStatus::Finished,
            'home_score' => 3,
            'away_score' => 1,
            'kickoff_at' => now()->subHours(3),
        ]);
        $market = PredictionMarket::where('code', 'match_result')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'home',
            'outcome_label' => 'Home Win',
            'probability' => 68,
        ]);
        PredictionResult::create([
            'prediction_id' => $prediction->id,
            'status' => PredictionStatus::Won,
            'actual_outcome' => 'Home Win',
            'home_score' => 3,
            'away_score' => 1,
            'resolved_at' => now(),
        ]);
        $slip = BettingSlip::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'status' => BettingSlipStatus::Won,
            'code_status' => BookingCodeStatus::Unavailable,
            'selections_count' => 1,
            'settled_at' => now(),
            'share_token' => Str::random(48),
            'meta' => ['created_from' => 'mobile_app'],
        ]);
        $slip->selections()->create([
            'prediction_id' => $prediction->id,
            'fixture_id' => $fixture->id,
            'home_team_name' => $fixture->homeTeam->name,
            'away_team_name' => $fixture->awayTeam->name,
            'league_name' => $fixture->league->name,
            'market_name' => $market->name,
            'outcome_label' => 'Home Win',
            'probability' => 68,
            'kickoff_at' => $fixture->kickoff_at,
            'sort_order' => 0,
        ]);

        $this->withToken($token)->getJson('/api/v1/mobile/slips')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'won')
            ->assertJsonPath('data.0.is_won', true)
            ->assertJsonPath('data.0.needs_celebration', true)
            ->assertJsonPath('data.0.selections.0.home_score', 3)
            ->assertJsonPath('data.0.selections.0.away_score', 1)
            ->assertJsonPath('data.0.selections.0.result', 'won');

        $this->withToken($token)->postJson('/api/v1/mobile/slips/'.$slip->share_token.'/keep')
            ->assertOk()
            ->assertJsonPath('data.kept', true);

        $this->withToken($token)->postJson('/api/v1/mobile/slips/'.$slip->share_token.'/celebrate')
            ->assertOk()
            ->assertJsonPath('data.needs_celebration', false);

        $this->withToken($token)->deleteJson('/api/v1/mobile/slips/'.$slip->share_token)
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->assertModelMissing($slip);
    }

    public function test_mobile_far_future_goal_streak_slip_returns_manual_listing_message(): void
    {
        $this->seed();
        Http::fake();

        $user = User::factory()->create();
        app(SubscriptionService::class)->activate(
            $user,
            Plan::where('slug', 'pro-monthly')->firstOrFail(),
        );
        $token = $this->tokenFor($user);
        $fixture = Fixture::factory()->create([
            'kickoff_at' => now()->addDays(120),
            'status' => FixtureStatus::Scheduled,
        ]);
        $market = PredictionMarket::where('code', 'away_team_streak_3')->firstOrFail();
        $prediction = Prediction::factory()->create([
            'fixture_id' => $fixture->id,
            'prediction_market_id' => $market->id,
            'outcome_code' => 'no',
            'outcome_label' => 'No',
            'probability' => 91,
            'is_recommended' => true,
        ]);

        $response = $this->withToken($token)
            ->postJson('/api/v1/mobile/slips', [
                'bookmaker' => 'sportybet',
                'prediction_ids' => [$prediction->id],
                'stake' => 1000,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('prediction_ids');

        $this->assertDatabaseCount('betting_slips', 0);
        $this->assertDatabaseCount('bookmaker_booking_codes', 0);
    }

    public function test_mobile_registration_and_public_plans(): void
    {
        $this->seed();
        $email = 'new-member@example.test';

        $this->postJson('/api/v1/mobile/auth/register', [
            'name' => 'New Member',
            'email' => $email,
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'device_name' => 'Test Phone',
        ])
            ->assertOk()
            ->assertJsonStructure([
                'access_token',
                'expires_at',
                'user' => ['id', 'name', 'email'],
            ]);

        $this->assertDatabaseHas('users', ['email' => $email, 'status' => 'active']);

        $this->getJson('/api/v1/mobile/plans')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'free'])
            ->assertJsonFragment(['slug' => 'pro-monthly'])
            ->assertJsonFragment(['max_selections' => 3]);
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
