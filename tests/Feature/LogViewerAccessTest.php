<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogViewerAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_open_the_log_viewer(): void
    {
        $this->seed();

        $admin = User::factory()->create([
            'role_id' => Role::where('slug', Role::ADMIN)->value('id'),
            'email_verified_at' => now(),
        ]);
        $member = User::factory()->create([
            'role_id' => Role::where('slug', Role::USER)->value('id'),
            'email_verified_at' => now(),
        ]);

        $this->actingAs($admin)->get('/log-viewer')->assertOk();
        $this->actingAs($member)->get('/log-viewer')->assertForbidden();
        $this->get('/log-viewer')->assertForbidden();
    }
}
