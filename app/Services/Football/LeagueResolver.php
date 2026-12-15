<?php

namespace App\Services\Football;

use App\Models\League;

class LeagueResolver
{
    /**
     * Match an importer league label to an existing Betly league.
     *
     * The primary feed names competitions "Spanish La Liga" or "Italian Serie
     * A", while free importers send "La Liga" and "Serie A". Matching by
     * country plus a suffixed name keeps history attached to the league the
     * site already publishes instead of creating a duplicate board.
     */
    public function resolve(string $name, ?string $country, int $season, string $providerId): League
    {
        $existing = League::query()->where('name', $name)->first();

        if ($existing) {
            return $existing;
        }

        $target = $this->normalise($name);
        $candidates = League::query()
            ->when($country !== null && $country !== '', fn ($query) => $query->where('country', $country))
            ->get();

        $match = $candidates
            ->filter(function (League $league) use ($target): bool {
                $candidate = $this->normalise($league->name);

                if ($candidate === $target) {
                    return true;
                }

                if ($target === '' || ! str_ends_with($candidate, ' '.$target)) {
                    return false;
                }

                // "German 2. Bundesliga" ends with "bundesliga" but belongs to
                // a different division. Country prefixes like "German" are
                // safe; anything with a digit (or an ordinal) is not.
                $prefix = trim(substr($candidate, 0, -strlen(' '.$target)));

                return $prefix !== '' && ! preg_match('/\d/', $prefix);
            })
            ->sortBy(fn (League $league): int => strlen($league->name))
            ->first();

        if ($match) {
            return $match;
        }

        return League::create([
            'provider_id' => $providerId,
            'name' => $name,
            'short_name' => $name,
            'country' => $country,
            'season' => $season,
            'is_active' => true,
            'priority' => 10,
        ]);
    }

    private function normalise(string $name): string
    {
        return trim((string) preg_replace('/\s+/', ' ', mb_strtolower($name)));
    }
}
