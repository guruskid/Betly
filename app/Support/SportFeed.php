<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Selects the active feed for each enabled sport: real provider fixtures when
 * that sport has them, otherwise the labelled demo fixtures for that sport.
 */
class SportFeed
{
    public static function apply(Builder $query): Builder
    {
        $realSports = static::realSports($query);

        return static::constrain(
            $query,
            $realSports,
            array_values(array_diff(SportCatalog::keys(), $realSports)),
        );
    }

    /**
     * @return array<int, string>
     */
    public static function realSports(Builder $query): array
    {
        return (clone $query)
            ->reorder()
            ->where('is_demo', false)
            ->whereIn('sport', SportCatalog::keys())
            ->distinct()
            ->pluck('sport')
            ->all();
    }

    /**
     * @param  array<int, string>  $realSports
     * @param  array<int, string>  $demoSports
     */
    public static function constrain(Builder $query, array $realSports, array $demoSports): Builder
    {
        return $query->where(function (Builder $query) use ($realSports, $demoSports): void {
            $applied = false;

            if ($realSports !== []) {
                $query->where(function (Builder $inner) use ($realSports): void {
                    $inner->whereIn('sport', $realSports)->where('is_demo', false);
                });
                $applied = true;
            }

            if ($demoSports !== []) {
                $callback = function (Builder $inner) use ($demoSports): void {
                    $inner->whereIn('sport', $demoSports)->where('is_demo', true);
                };

                $applied ? $query->orWhere($callback) : $query->where($callback);
            }

            if (! $applied && $demoSports === []) {
                $query->whereRaw('1 = 0');
            }
        });
    }

    public static function forSport(Builder $query, string $sport): Builder
    {
        $hasReal = (clone $query)
            ->where('sport', $sport)
            ->where('is_demo', false)
            ->exists();

        return $query
            ->where('sport', $sport)
            ->when($hasReal, fn (Builder $query) => $query->where('is_demo', false), fn (Builder $query) => $query->where('is_demo', true));
    }
}
