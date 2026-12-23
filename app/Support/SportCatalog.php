<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Enabled sports from config/betly.php.
 *
 * Tabs only render sports that are both enabled and wired up; an enabled
 * sport with no feed/model is a configuration mistake, not an empty tab.
 */
class SportCatalog
{
    /**
     * @return array<string, string> key => label
     */
    public static function enabled(): array
    {
        $configured = (array) config('betly.sports', []);
        $sports = [];

        foreach ($configured as $key => $meta) {
            $key = strtolower(trim((string) $key));

            if ($key === '' || ! is_array($meta) || ! (bool) ($meta['enabled'] ?? false)) {
                continue;
            }

            $sports[$key] = (string) ($meta['label'] ?? Str::headline($key));
        }

        return $sports === [] ? ['football' => 'Football'] : $sports;
    }

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(static::enabled());
    }

    public static function default(): string
    {
        return static::keys()[0] ?? 'football';
    }

    public static function resolve(?string $sport): string
    {
        $sport = strtolower(trim((string) $sport));

        return $sport !== '' && array_key_exists($sport, static::enabled())
            ? $sport
            : static::default();
    }

    public static function label(?string $sport): string
    {
        $key = static::resolve($sport);

        return static::enabled()[$key] ?? Str::headline($key);
    }

    /**
     * @return array<int, array{key: string, label: string}>
     */
    public static function options(): array
    {
        return collect(static::enabled())
            ->map(fn (string $label, string $key): array => [
                'key' => $key,
                'label' => $label,
            ])
            ->values()
            ->all();
    }
}
