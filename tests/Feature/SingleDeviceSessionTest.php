<?php

namespace Tests\Feature;

use App\Models\MobileAccessToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class SingleDeviceSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_login_revokes_web_sessions_and_other_mobile_tokens(): void
    {
        $this->seed();
        config(['session.driver' => 'database']);
        $user = User::factory()->create([
            'email' => 'single@example.test',
            'password' => Hash::make('Password1234'),
        ]);

        $this->insertWebSession($user, 'old-web-session');
        $this->mobileToken($user, 'old-phone');

        $response = $this->postJson('/api/v1/mobile/auth/login', [
            'email' => 'single@example.test',
            'password' => 'Password1234',
            'device_name' => 'New phone',
        ])->assertOk();

        $this->assertNotEmpty($response->json('access_token'));
        $this->assertDatabaseHas('sessions', [
            'user_id' => $user->id,
            'revoked_reason' => 'new_login',
        ]);
        $this->assertSame(1, MobileAccessToken::whereBelongsTo($user)->whereNull('revoked_at')->count());
        $this->assertSame('New phone', MobileAccessToken::whereBelongsTo($user)->whereNull('revoked_at')->value('name'));
        $this->assertSame(1, MobileAccessToken::whereBelongsTo($user)->whereNotNull('revoked_at')->count());
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'auth.session.claimed',
        ]);
    }

    public function test_web_login_revokes_mobile_tokens_and_other_browser_sessions(): void
    {
        $this->seed();
        config(['session.driver' => 'database']);
        $user = User::factory()->create([
            'email' => 'single-web@example.test',
            'password' => Hash::make('Password1234'),
            'remember_token' => 'old-remember-token',
        ]);

        $this->insertWebSession($user, 'other-browser-session');
        $this->mobileToken($user, 'phone');

        $this->post('/login', [
            'email' => 'single-web@example.test',
            'password' => 'Password1234',
        ])->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('sessions', [
            'id' => 'other-browser-session',
            'revoked_reason' => 'new_login',
        ]);
        $this->assertSame(1, $user->mobileAccessTokens()->whereNotNull('revoked_at')->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $user->id)->whereNull('revoked_at')->count());
        $this->assertNotSame('old-remember-token', $user->fresh()->remember_token);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'auth.session.claimed',
        ]);
    }

    public function test_mobile_login_uses_one_token_per_account(): void
    {
        $this->seed();
        $user = User::factory()->create([
            'email' => 'two-phones@example.test',
            'password' => Hash::make('Password1234'),
        ]);

        $this->postJson('/api/v1/mobile/auth/login', [
            'email' => 'two-phones@example.test',
            'password' => 'Password1234',
            'device_name' => 'Phone A',
        ])->assertOk();

        $this->postJson('/api/v1/mobile/auth/login', [
            'email' => 'two-phones@example.test',
            'password' => 'Password1234',
            'device_name' => 'Phone B',
        ])->assertOk();

        $this->assertSame(1, MobileAccessToken::whereBelongsTo($user)->whereNull('revoked_at')->count());
        $this->assertSame('Phone B', MobileAccessToken::whereBelongsTo($user)->whereNull('revoked_at')->value('name'));
        $this->assertSame(1, MobileAccessToken::whereBelongsTo($user)->whereNotNull('revoked_at')->count());
    }

    private function insertWebSession(User $user, string $id): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Old browser',
            'payload' => base64_encode(serialize([])),
            'last_activity' => now()->timestamp,
        ]);
    }

    private function mobileToken(User $user, string $name): void
    {
        $user->mobileAccessTokens()->create([
            'token_hash' => hash('sha256', 'predit_'.Str::random(40)),
            'name' => $name,
            'last_used_at' => now()->subHour(),
            'expires_at' => now()->addDay(),
        ]);
    }
}
