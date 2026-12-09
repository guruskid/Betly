<?php

namespace Tests\Feature;

use App\Services\ProviderCircuitBreaker;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Tests\TestCase;

class ProviderCircuitBreakerTest extends TestCase
{
    public function test_opens_after_threshold_and_short_circuits_provider_calls(): void
    {
        Cache::flush();
        $breaker = new ProviderCircuitBreaker(failureThreshold: 2, cooldownSeconds: 60);

        foreach ([1, 2] as $attempt) {
            try {
                $breaker->call('provider-test', fn () => throw new RuntimeException('failure '.$attempt));
            } catch (RuntimeException) {
            }
        }

        $this->assertTrue($breaker->isOpen('provider-test'));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('circuit is open');
        $breaker->call('provider-test', fn (): bool => true);
    }
}
