<?php

namespace Tests\Feature;

use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\SafetyController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Middleware\EnsureNotSelfExcluded;
use App\Models\User;
use App\Services\TwoFactorAuthenticationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_totp_accepts_the_current_code_and_one_period_of_clock_drift(): void
    {
        $service = app(TwoFactorAuthenticationService::class);
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertTrue($service->verifyCode($secret, '287082', 59));
        $this->assertTrue($service->verifyCode($secret, '287082', 89));
        $this->assertFalse($service->verifyCode($secret, '287082', 119));
        $this->assertFalse($service->verifyCode($secret, '12345', 59));
    }

    public function test_user_can_enable_two_factor_with_password_and_valid_totp(): void
    {
        $this->registerSecurityRoutes();
        $this->travelTo(Carbon::createFromTimestampUTC(59));
        $user = User::factory()->create(['password' => Hash::make('Password123')]);
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $user->forceFill(['two_factor_secret' => $secret])->save();

        $response = $this->actingAs($user)->postJson('/two-factor/enable', [
            'current_password' => 'Password123',
            'code' => '287082',
        ]);

        $response->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonCount(8, 'recovery_codes');
        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);
        $this->assertCount(8, $user->fresh()->two_factor_recovery_codes);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'two_factor.enabled',
        ]);
    }

    public function test_password_login_requires_two_factor_challenge_before_authenticating(): void
    {
        $this->registerSecurityRoutes();
        $this->travelTo(Carbon::createFromTimestampUTC(59));
        $service = app(TwoFactorAuthenticationService::class);
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $user = User::factory()->create([
            'password' => Hash::make('Password123'),
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $service->hashRecoveryCodes(['RECOVERY-CODE-01']),
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'Password123',
        ])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
        $this->assertEquals($user->id, session('auth.two_factor.user_id'));

        $this->post('/two-factor-challenge', ['code' => '287082'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNull(session('auth.two_factor'));
        $this->assertDatabaseHas('login_activities', [
            'user_id' => $user->id,
            'successful' => true,
        ]);
    }

    public function test_self_exclusion_persists_for_the_validated_duration(): void
    {
        $this->registerSecurityRoutes();
        $this->freezeTime();
        $user = User::factory()->create();

        $this->actingAs($user)->post('/dashboard/safety/self-exclusion', [
            'duration' => '7_days',
            'risk_acknowledged' => '1',
        ])->assertRedirect();

        $this->assertTrue($user->fresh()->self_excluded_until->between(
            now()->addDays(7)->subSecond(),
            now()->addDays(7)->addSecond(),
        ));
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'responsible_gambling.self_excluded',
        ]);
    }

    public function test_self_excluded_user_is_redirected_before_a_betting_mutation(): void
    {
        $user = User::factory()->create(['self_excluded_until' => now()->addDay()]);
        Route::post('/betting-mutation', fn (): Response => response('mutated'))
            ->middleware(['web', 'auth', EnsureNotSelfExcluded::class]);

        $response = $this->actingAs($user)
            ->from('/builder')
            ->post('/betting-mutation');

        $response->assertRedirect('/builder')
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'self-exclusion'));
        $this->assertTrue($user->fresh()->isSelfExcluded());
    }

    private function registerSecurityRoutes(): void
    {
        Route::middleware('web')->group(function (): void {
            Route::get('/two-factor/setup', [TwoFactorController::class, 'setup']);
            Route::post('/two-factor/enable', [TwoFactorController::class, 'enable']);
            Route::post('/two-factor/disable', [TwoFactorController::class, 'disable']);
            Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create']);
            Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store']);
            Route::patch('/dashboard/safety', [SafetyController::class, 'update']);
            Route::post('/dashboard/safety/self-exclusion', [SafetyController::class, 'selfExclude']);
            Route::post('/dashboard/safety/self-exclusion/end', [SafetyController::class, 'deactivateSelfExclusion']);
            Route::get('/dashboard/account-security', [AccountSecurityController::class, 'index']);
        });
    }
}
