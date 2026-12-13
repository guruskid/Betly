<?php

namespace App\Services\Football;

use Illuminate\Support\Str;

/**
 * Team-name matching shared by every bookmaker driver.
 *
 * Bookmaker feeds shorten or expand club names differently ("Wolves" for
 * Wolverhampton Wanderers, "Hamburg" for Hamburger SV, "Inter" for Inter
 * Milan). The canonical aliases below keep those from being false negatives.
 */
final class TeamNameMatcher
{
    /**
     * @var array<string, string>
     */
    private const ALIASES = [
        'wolves' => 'wolverhampton',
        'wolverhampton wanderers' => 'wolverhampton',
        'spurs' => 'tottenham',
        'qpr' => 'queens park rangers',
        'sheffield weds' => 'sheffield wednesday',
        "nott'm forest" => 'nottingham forest',
        'nottm forest' => 'nottingham forest',
        'nottingham forest' => 'nottingham forest',
        'man city' => 'manchester city',
        'man utd' => 'manchester united',
        'man united' => 'manchester united',
        'boro' => 'middlesbrough',
        'psg' => 'paris saint germain',
        'inter' => 'inter milan',
        'internazionale' => 'inter milan',
        'gladbach' => 'borussia monchengladbach',
        'mgladbach' => 'borussia monchengladbach',
        'hamburg' => 'hamburger',
        'schalke' => 'schalke 04',
        'stade rennais' => 'rennes',
        'stade rennais fc' => 'rennes',
        'celta vigo' => 'celta',
        'az alkmaar' => 'az',
        'sk sturm graz' => 'sturm graz',
        'tsg 1899 hoffenheim' => 'hoffenheim',
        'atl madrid' => 'atletico madrid',
        'ath madrid' => 'atletico madrid',
        'ath bilbao' => 'athletic bilbao',
        'athletic club' => 'athletic bilbao',
        'sociedad' => 'real sociedad',
        'betis' => 'real betis',
        'barca' => 'barcelona',
        'dortmund' => 'borussia dortmund',
        'leverkusen' => 'bayer leverkusen',
        'leipzig' => 'rb leipzig',
        'frankfurt' => 'eintracht frankfurt',
        'juve' => 'juventus',
        'newcastle' => 'newcastle united',
        'brighton' => 'brighton hove albion',
        'west ham' => 'west ham united',
        'leicester' => 'leicester city',
        'leeds' => 'leeds united',
        'stoke' => 'stoke city',
        'swansea' => 'swansea city',
        'hull' => 'hull city',
        'west brom' => 'west bromwich albion',
        'sheffield utd' => 'sheffield united',
        'bayern' => 'bayern munich',
    ];

    public static function matches(string $feed, string $ours): bool
    {
        $feedKey = self::normalise($feed);
        $ourKey = self::normalise($ours);
        $left = self::normalise(self::ALIASES[$feedKey] ?? $feed);
        $right = self::normalise(self::ALIASES[$ourKey] ?? $ours);

        if ($left === '' || $right === '') {
            return false;
        }

        return $left === $right
            || str_contains($left, $right)
            || str_contains($right, $left)
            || TeamNameKey::matches($feed, $ours)
            || TeamNameKey::matches($left, $right);
    }

    private static function normalise(string $value): string
    {
        $value = Str::ascii($value);
        $value = strtolower($value);
        $value = preg_replace('/[^a-z0-9 ]+/', ' ', $value) ?? '';
        $value = preg_replace('/\s+/', ' ', $value) ?? '';
        $value = preg_replace('/\b(fc|afc|cf|sc|ac|bc|sv|sk|utd|united|town|city|club|calcio)\b/', ' ', $value) ?? '';

        return trim(preg_replace('/\s+/', ' ', $value) ?? '');
    }
}
