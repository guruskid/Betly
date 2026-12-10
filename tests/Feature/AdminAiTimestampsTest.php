<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Prediction\PredictionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class AdminAiTimestampsTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_page_renders_human_readable_timestamps(): void
    {
        $this->seed();

        $admin = User::factory()->create([
            'role_id' => Role::where('slug', Role::ADMIN)->value('id'),
            'email_verified_at' => now(),
        ]);

        SystemSetting::put('ai.last_run_at', '2026-12-10T10:45:35+01:00', 'datetime', 'ai');
        SystemSetting::put('ai.last_trained_at', '2026-12-10T11:13:25+01:00', 'datetime', 'ai');

        $this->mock(PredictionService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('engineHealth')->once()->andReturn([
                'available' => true,
                'status' => 'ok',
                'service' => 'Betly AI Engine',
                'version' => '1.0.0',
                'model_loaded' => true,
            ]);

            $mock->shouldReceive('engineModelInfo')->once()->andReturn([
                'version' => 'betly-xgb-1.0.0',
                'samples' => 1438,
                'minimum_samples' => 300,
                'trained_at' => '2026-12-10T10:13:25.037103+00:00',
                'experimental' => false,
                'metrics' => [
                    'outcome_accuracy' => 0.5063,
                    'outcome_log_loss' => 1.0094,
                ],
            ]);
        });

        $this->actingAs($admin)
            ->get(route('admin.ai.index'))
            ->assertOk()
            ->assertSee('10 Dec 2026, 11:13 WAT')
            ->assertSee('10 Dec 2026, 10:45 WAT')
            ->assertDontSee('2026-12-10T10:13:25');
    }
}
