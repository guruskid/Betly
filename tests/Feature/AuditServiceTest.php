<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class AuditServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_records_actor_target_state_and_request_metadata_without_secrets(): void
    {
        $actor = User::factory()->create();
        $target = User::factory()->create(['password' => 'initial-secret']);
        $before = app(AuditService::class)->snapshot($target);
        $target->update(['name' => 'Updated Name']);
        $request = Request::create('/admin/users/'.$target->id, 'PATCH', server: [
            'REMOTE_ADDR' => '203.0.113.10',
            'HTTP_USER_AGENT' => 'ReliabilityTest/1.0',
        ]);
        $request->setUserResolver(fn (): User => $actor);

        app(AuditService::class)->record(
            'user.updated',
            $target,
            $before,
            app(AuditService::class)->snapshot($target),
            $request,
        );

        $log = AuditLog::query()->sole();
        $this->assertSame($actor->id, $log->user_id);
        $this->assertSame($target->getMorphClass(), $log->auditable_type);
        $this->assertSame('Updated Name', $log->after['name']);
        $this->assertArrayNotHasKey('password', $log->after);
        $this->assertSame('203.0.113.10', $log->ip_address);
        $this->assertSame('ReliabilityTest/1.0', $log->user_agent);
    }
}
