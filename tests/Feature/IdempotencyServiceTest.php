<?php

namespace Tests\Feature;

use App\Exceptions\IdempotencyConflictException;
use App\Models\IdempotencyKey;
use App\Services\IdempotencyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdempotencyServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_key_returns_the_original_result_without_repeating_the_operation(): void
    {
        $calls = 0;
        $service = app(IdempotencyService::class);

        $first = $service->execute('booking:test', 'same-key', ['slip_id' => 5], function () use (&$calls): array {
            $calls++;

            return ['booking_code' => 'ABC123'];
        });
        $duplicate = $service->execute('booking:test', 'same-key', ['slip_id' => 5], function () use (&$calls): array {
            $calls++;

            return ['booking_code' => 'SHOULD_NOT_RUN'];
        });

        $this->assertSame(1, $calls);
        $this->assertFalse($first['replayed']);
        $this->assertTrue($duplicate['replayed']);
        $this->assertSame(['booking_code' => 'ABC123'], $duplicate['value']);
        $this->assertSame(1, IdempotencyKey::count());
    }

    public function test_duplicate_key_rejects_different_request_content(): void
    {
        $service = app(IdempotencyService::class);
        $service->execute('billing:test', 'payment-ref', ['plan_id' => 1], fn (): int => 10);

        $this->expectException(IdempotencyConflictException::class);
        $service->execute('billing:test', 'payment-ref', ['plan_id' => 2], fn (): int => 20);
    }
}
