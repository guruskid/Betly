<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_register_and_is_sent_to_verification(): void
    {
        $this->seed();

        $response = $this->post('/register', [
            'name' => 'Test Analyst',
            'email' => 'analyst@example.test',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'timezone' => 'Africa/Lagos',
            'terms' => '1',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'analyst@example.test']);

        $this->get('/dashboard')->assertRedirect(route('verification.notice'));
        $this->get('/email/verify')->assertOk()->assertSee('Verify your email');
    }

    public function test_a_verified_user_can_log_in_and_view_the_dashboard(): void
    {
        $this->seed();
        $user = User::factory()->create([
            'email' => 'verified@example.test',
            'password' => Hash::make('Password123'),
            'role_id' => Role::where('slug', Role::USER)->value('id'),
            'email_verified_at' => now(),
        ]);

        $this->post('/login', [
            'email' => 'verified@example.test',
            'password' => 'Password123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->get('/dashboard')->assertOk()->assertSee('My dashboard');
    }

    public function test_suspended_users_cannot_log_in(): void
    {
        $this->seed();

        $user = User::factory()->create([
            'email' => 'suspended@example.test',
            'password' => Hash::make('Password123'),
            'status' => 'suspended',
            'role_id' => Role::where('slug', Role::USER)->value('id'),
        ]);

        $this->post('/login', [
            'email' => 'suspended@example.test',
            'password' => 'Password123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $this->seed();

        $this->post('/login', [
            'email' => 'missing@example.test',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_admin_console_requires_an_admin_role(): void
    {
        $this->seed();
        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);

        $member = User::factory()->create([
            'role_id' => Role::where('slug', Role::USER)->value('id'),
            'email_verified_at' => now(),
        ]);

        $this->actingAs($member)->get('/admin')->assertForbidden();

        $admin = User::factory()->create([
            'role_id' => Role::where('slug', Role::ADMIN)->value('id'),
            'email_verified_at' => now(),
        ]);

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Platform overview');
    }

    public function test_guests_are_redirected_from_the_dashboard(): void
    {
        $this->seed();

        $this->get('/dashboard')->assertRedirect(route('login'));
    }
}
