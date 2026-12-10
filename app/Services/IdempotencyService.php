<?php

namespace App\Services;

use App\Exceptions\IdempotencyConflictException;
use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Database\QueryException;
use Throwable;

class IdempotencyService
{
    /**
     * @return array{value: mixed, replayed: bool}
     */
    public function execute(string $scope, string $key, mixed $payload, Closure $operation): array
    {
        $fingerprint = hash('sha256', serialize($payload));

        try {
            $record = IdempotencyKey::create([
                'scope' => $scope,
                'key' => hash('sha256', $key),
                'fingerprint' => $fingerprint,
                'status' => 'processing',
            ]);
        } catch (QueryException $exception) {
            if ($this->isDuplicateKey($exception)) {
                return $this->duplicateResult($scope, hash('sha256', $key), $fingerprint);
            }

            throw $exception;
        }

        try {
            $value = $operation();
            $response = is_scalar($value) || is_array($value) || $value === null ? $value : (string) $value;

            $record->update([
                'status' => 'completed',
                'response' => ['value' => $response],
                'completed_at' => now(),
            ]);

            return ['value' => $value, 'replayed' => false];
        } catch (Throwable $exception) {
            $record->delete();

            throw $exception;
        }
    }

    public function forget(string $scope, string $key): void
    {
        IdempotencyKey::query()
            ->where('scope', $scope)
            ->where('key', hash('sha256', $key))
            ->delete();
    }

    /**
     * @return array{value: mixed, replayed: bool}
     */
    private function duplicateResult(string $scope, string $key, string $fingerprint): array
    {
        $record = IdempotencyKey::query()
            ->where('scope', $scope)
            ->where('key', $key)
            ->firstOrFail();

        if (! hash_equals($record->fingerprint, $fingerprint)) {
            throw new IdempotencyConflictException('This idempotency key was already used for a different request.');
        }

        if ($record->status !== 'completed') {
            throw new IdempotencyConflictException('The original operation is still being processed.');
        }

        return [
            'value' => $record->response['value'] ?? null,
            'replayed' => true,
        ];
    }

    private function isDuplicateKey(QueryException $exception): bool
    {
        return in_array((int) ($exception->errorInfo[1] ?? 0), [1062, 19], true);
    }
}
