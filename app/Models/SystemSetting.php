<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

#[Fillable(['key', 'value', 'type', 'group', 'description', 'is_public', 'updated_by'])]
class SystemSetting extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
        ];
    }

    /**
     * Per-request memo of the whole settings map. The cache store was hit once
     * per lookup, which showed up as dozens of round-trips on the mobile
     * bootstrap.
     *
     * @var array<string, string>|null
     */
    private static ?array $memo = null;

    private static ?object $memoRequest = null;

    protected static function booted(): void
    {
        static::saved(function (): void {
            Cache::forget('system_settings.all');
            self::forgetMemo();
        });
        static::deleted(function (): void {
            Cache::forget('system_settings.all');
            self::forgetMemo();
        });
    }

    public static function forgetMemo(): void
    {
        self::$memo = null;
        self::$memoRequest = null;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $request = app()->bound('request') ? app('request') : null;

        if (self::$memo === null || self::$memoRequest !== $request) {
            self::$memo = Cache::rememberForever('system_settings.all', fn (): array => static::query()->pluck('value', 'key')->all());
            self::$memoRequest = $request;
        }

        return self::$memo[$key] ?? $default;
    }

    public static function put(string $key, mixed $value, string $type = 'string', string $group = 'general', ?string $description = null): self
    {
        self::forgetMemo();

        return static::updateOrCreate(
            ['key' => $key],
            [
                'value' => is_array($value) ? json_encode($value) : (string) $value,
                'type' => $type,
                'group' => $group,
                'description' => $description,
            ],
        );
    }
}
