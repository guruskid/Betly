<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class ProviderCircuitBreaker
{
    public function __construct(
        private readonly int $failureThreshold = 3,
        private readonly int $cooldownSeconds = 120,
    ) {}

    public function isOpen(string $provider): bool
    {
        return (int) Cache::get($this->openKey($provider), 0) > now()->timestamp;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    public function call(string $provider, Closure $operation): mixed
    {
        if ($this->isOpen($provider)) {
            throw new RuntimeException("Provider circuit is open for {$provider}.");
        }

        try {
            $result = $operation();
            $this->recordSuccess($provider);

            return $result;
        } catch (\Throwable $exception) {
            $this->recordFailure($provider);

            throw $exception;
        }
    }

    public function recordSuccess(string $provider): void
    {
        Cache::forget($this->failureKey($provider));
        Cache::forget($this->openKey($provider));
    }

    public function recordFailure(string $provider): void
    {
        $ttl = max($this->cooldownSeconds, 60);

        if (Cache::add($this->failureKey($provider), 1, $ttl)) {
            $failures = 1;
        } else {
            $incremented = Cache::increment($this->failureKey($provider));
            $failures = $incremented === false
                ? (int) Cache::get($this->failureKey($provider), 0) + 1
                : (int) $incremented;
            Cache::put($this->failureKey($provider), $failures, $ttl);
        }

        if ($failures >= $this->failureThreshold) {
            Cache::put($this->openKey($provider), now()->addSeconds($this->cooldownSeconds)->timestamp, $this->cooldownSeconds);
        }
    }

    private function failureKey(string $provider): string
    {
        return "provider-health:{$provider}:failures";
    }

    private function openKey(string $provider): string
    {
        return "provider-health:{$provider}:open-until";
    }
}
