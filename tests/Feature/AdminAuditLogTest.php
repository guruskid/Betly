<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_log_filters_by_action_actor_and_resource(): void
    {
        $this->seed();
        $admin = $this->admin();
        $actor = User::factory()->create(['name' => 'Ada Auditor']);
        $other = User::factory()->create(['name' => 'Ben Builder']);

        AuditLog::create([
            'user_id' => $actor->id,
            'action' => 'plan.updated',
            'auditable_type' => 'App\\Models\\Plan',
            'auditable_id' => 2,
            'before' => ['price' => 5000],
            'after' => ['price' => 6000],
            'ip_address' => '10.0.0.1',
            'user_agent' => 'Audit Test Browser',
        ]);
        AuditLog::create([
            'user_id' => $other->id,
            'action' => 'user.updated',
            'auditable_type' => 'App\\Models\\User',
            'auditable_id' => 99,
            'ip_address' => '10.0.0.2',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index', ['action' => 'plan.updated']))
            ->assertOk()
            ->assertSee('plan.updated')
            ->assertSee('Ada Auditor')
            ->assertSee('10.0.0.1')
            ->assertDontSee('10.0.0.2');

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index', ['user' => $actor->id, 'resource' => 'App\\Models\\Plan']))
            ->assertOk()
            ->assertSee('plan.updated')
            ->assertSee('10.0.0.1')
            ->assertDontSee('10.0.0.2');

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index', ['q' => 'Audit Test Browser']))
            ->assertOk()
            ->assertSee('plan.updated')
            ->assertSee('10.0.0.1')
            ->assertDontSee('10.0.0.2');
    }

    public function test_audit_log_export_returns_csv(): void
    {
        $this->seed();
        $admin = $this->admin();

        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'setting.updated',
            'auditable_type' => 'App\\Models\\SystemSetting',
            'auditable_id' => 3,
            'after' => ['value' => 'live'],
            'ip_address' => '127.0.0.1',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.export'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertDownload();
    }

    public function test_non_admins_cannot_open_the_audit_log(): void
    {
        $this->seed();
        $member = User::factory()->create([
            'role_id' => Role::where('slug', Role::USER)->value('id'),
        ]);

        $this->actingAs($member)
            ->get(route('admin.audit-logs.index'))
            ->assertForbidden();
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role_id' => Role::where('slug', Role::ADMIN)->value('id'),
        ]);
    }
}
