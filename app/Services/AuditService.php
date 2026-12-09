<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\SystemSetting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Throwable;

class AuditService
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        string $action,
        ?Model $auditable = null,
        ?array $before = null,
        ?array $after = null,
        ?Request $request = null,
    ): ?AuditLog {
        try {
            return AuditLog::create([
                'user_id' => $request?->user()?->id,
                'action' => $action,
                'auditable_type' => $auditable?->getMorphClass(),
                'auditable_id' => $auditable?->getKey(),
                'before' => $this->safeAttributes($before, $auditable),
                'after' => $this->safeAttributes($after, $auditable),
                'ip_address' => $request?->ip(),
                'user_agent' => $request?->userAgent(),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function snapshot(?Model $model): ?array
    {
        return $model ? $this->safeAttributes($model->getAttributes(), $model) : null;
    }

    /**
     * @param  array<string, mixed>|null  $attributes
     * @return array<string, mixed>|null
     */
    private function safeAttributes(?array $attributes, ?Model $model): ?array
    {
        if ($attributes === null) {
            return null;
        }

        $sensitive = array_merge(
            ['password', 'remember_token', 'api_key', 'api_secret', 'secret', 'token'],
            $model?->getHidden() ?? [],
        );

        $safe = collect($attributes)
            ->reject(fn (mixed $value, string $key): bool => in_array($key, $sensitive, true))
            ->map(fn (mixed $value): mixed => $this->redactNestedSecrets($value))
            ->all();

        if ($model instanceof SystemSetting && preg_match('/(secret|token|password|api[_-]?key)/i', (string) ($safe['key'] ?? ''))) {
            $safe['value'] = '[redacted]';
        }

        return $safe;
    }

    private function redactNestedSecrets(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        return collect($value)->mapWithKeys(function (mixed $nested, string|int $key): array {
            if (is_string($key) && preg_match('/(secret|token|password|authorization|api[_-]?key|lookup_headers)/i', $key)) {
                return [$key => '[redacted]'];
            }

            return [$key => $this->redactNestedSecrets($nested)];
        })->all();
    }
}
