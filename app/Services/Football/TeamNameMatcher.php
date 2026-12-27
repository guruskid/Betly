<?php

namespace App\Services\Football;

use Illuminate\Support\Str;

/**
 * Team-name matching shared by every bookmaker driver.
 *
 * Bookmaker feeds shorten or expand club names differently ("Wolves" for
 * Wolverhampton Wanderers, "Hamburg" for Hamburger SV, "Inter" for Inter
 * Milan). The canonical aliases below keep those from being false negatives;
 * the structural rules in {@see TeamNameKey} handle legal forms, suffixes and
 * spelling differences without merging genuinely different clubs.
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
        'hearts' => 'heart of midlothian',
        'heart of midlothian' => 'heart of midlothian',
        'hibs' => 'hibernian',
        'sheffield weds' => 'sheffield wednesday',
        'nott m forest' => 'nottingham forest',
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
        'az alkmaar' => 'alkmaar',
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
        'cardiff met' => 'cardiff metropolitan university',
        'royal charleroi sc' => 'sporting charleroi',
        'royal charleroi' => 'sporting charleroi',
        'charleroi' => 'sporting charleroi',
        'cologne' => '1 fc koln',
        'bodoe glimt' => 'bodo glimt',
        'bodoe/glimt' => 'bodo/glimt',
        'borneo samarinda' => 'pusamania borneo',
        'js omrane' => 'jeunesse sportive omrane',
        'nrb teleghma' => 'teleghma',
        'nrb nezla' => 'irb nezla',
        'kahrabaa ismailia' => 'kahraba ismailia',
        'karbalaa' => 'karbala',
        'maccabi achi nazareth' => 'maccabi ahi nazareth',
        'hapoel acre fc' => 'hapoel acre',
        'sabail' => 'sebail',
        'sabail fk' => 'sebail',
        'baniyas' => 'bani yas',
        'baku' => 'baku sportinq',
        'baku sc' => 'baku sportinq',
        'cabrayil' => 'cebrayil',
        'rahmatganj' => 'rahmatgonj',
        'rahmatganj mfs' => 'rahmatgonj mfs',
        'muang thong united' => 'muangthong united',
        'llanelli town' => 'llanelli',
        'hapoel katamon' => 'hapoel jerusalem',
        'hapoel katamon jerusalem' => 'hapoel jerusalem',
    ];

    public static function matches(string $feed, string $ours): bool
    {
        if (trim($feed) === '' || trim($ours) === '') {
            return false;
        }

        $feed = self::resolveAlias($feed);
        $ours = self::resolveAlias($ours);

        return TeamNameKey::matches($feed, $ours);
    }

    /**
     * Replace a provider's short name with the canonical club name.
     *
     * The lookup key keeps descriptive words ("United", "City") so that
     * "Newcastle" can expand to "Newcastle United" while "Manchester United"
     * and "Manchester City" stay distinct.
     */
    private static function resolveAlias(string $name): string
    {
        $key = Str::ascii($name);
        $key = strtolower($key);
        $key = preg_replace('/[^a-z0-9 ]+/', ' ', $key) ?? '';
        $key = preg_replace('/\s+/', ' ', $key) ?? '';
        $key = trim($key);

        return self::ALIASES[$key] ?? $name;
    }
}
