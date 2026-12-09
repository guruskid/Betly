<?php

namespace App\Services\Football;

use Illuminate\Support\Str;

/**
 * Builds a provider-independent identity key for a club name.
 *
 * Different feeds call the same club "Sutton", "Sutton United" or "Sutton Utd".
 * Removing legal forms ("FC", "SC") and allowing descriptive suffixes ("United",
 * "City", "Town") gives those names the same key while keeping genuinely
 * different clubs apart ("Manchester United" vs "Manchester City", "Bristol
 * City" vs "Bristol Rovers").
 */
class TeamNameKey
{
    /**
     * Legal forms that never identify a club.
     *
     * @var array<int, string>
     */
    public const LEGAL_TOKENS = [
        'fc', 'afc', 'acf', 'cf', 'sc', 'ac', 'bc', 'sv', 'sk', 'bk', 'if', 'ff', 'fk', 'kv', 'vv',
        'aif', 'nk', 'cfc', 'ud', 'osc', 'sco', 'ssc', 'as', 'ss', 'calcio', 'club', 'clube',
        'us', 'ca', 'vfb', 'vfl', 'tsg', 'bsc', 'fsv', 'spvgg', 'vfr', 'rsc', 'rcd', 'ksc',
        'dsc', 'ogc', 'olympique',
    ];

    /**
     * Descriptive words a provider may append to the core name.
     *
     * @var array<int, string>
     */
    public const SUFFIX_TOKENS = [
        'united', 'utd', 'town', 'city', 'rovers', 'wanderers', 'harriers', 'moors', 'county',
        'north', 'end', 'futbol', 'balompie', 'athletic', 'vigo', 'nijmegen', 'alkmaar', 'tilburg',
        'rotterdam', 'amsterdam', 'eindhoven', 'de', 'do', 'da', 'e', 'the',
    ];

    /**
     * Name pairs that look like the same club but are different teams.
     *
     * "Dundee" and "Dundee United" both play in the Scottish Premiership, and
     * "Oxford" is Oxford United while "Oxford City" is a separate club. The
     * suffix rule would otherwise fold them together.
     *
     * @var array<int, array{0: string, 1: string}>
     */
    public const DISTINCT_PAIRS = [
        ['dundee', 'dundee united'],
        ['oxford', 'oxford city'],
        ['bristol city', 'bristol rovers'],
    ];

    /**
     * Common transliterations that differ between providers.
     *
     * @var array<string, string>
     */
    private const TRANSLITERATIONS = [
        'munchen' => 'munich',
        'koln' => 'cologne',
        'nurnberg' => 'nuremberg',
    ];

    /**
     * @return array<int, string>
     */
    public static function tokens(string $name): array
    {
        $value = Str::ascii($name);
        $value = strtolower($value);
        $value = preg_replace('/[^a-z0-9 ]+/', ' ', $value) ?? '';
        $value = preg_replace('/\s+/', ' ', $value) ?? '';
        $value = trim($value);

        $tokens = array_values(array_filter(
            explode(' ', $value),
            fn (string $token): bool => $token !== ''
                && ! in_array($token, self::LEGAL_TOKENS, true)
                && ! preg_match('/^(?:1[89][0-9]{2}|20[0-9]{2}|0[0-9]|[1-9])$/', $token),
        ));

        return array_map(
            fn (string $token): string => self::TRANSLITERATIONS[$token] ?? ($token === 'utd' ? 'united' : $token),
            $tokens,
        );
    }

    public static function for(string $name): string
    {
        return implode(' ', self::tokens($name));
    }

    /**
     * Do two names describe the same club?
     */
    public static function matches(string $left, string $right): bool
    {
        return self::matchesTokens(self::tokens($left), self::tokens($right));
    }

    /**
     * Do two already-built identity keys describe the same club?
     */
    public static function matchesKey(string $left, string $right): bool
    {
        return self::matchesTokens(explode(' ', $left), explode(' ', $right));
    }

    /**
     * @param  array<int, string>  $left
     * @param  array<int, string>  $right
     */
    public static function matchesTokens(array $left, array $right): bool
    {
        $left = array_values(array_filter($left, fn (string $token): bool => $token !== ''));
        $right = array_values(array_filter($right, fn (string $token): bool => $token !== ''));

        if ($left === [] || $right === []) {
            return false;
        }

        if ($left === $right) {
            return true;
        }

        [$shorter, $longer] = count($left) <= count($right) ? [$left, $right] : [$right, $left];

        if (array_slice($longer, 0, count($shorter)) !== $shorter) {
            return false;
        }

        if (array_diff(array_slice($longer, count($shorter)), self::SUFFIX_TOKENS) !== []) {
            return false;
        }

        return ! in_array(
            [implode(' ', $shorter), implode(' ', $longer)],
            self::DISTINCT_PAIRS,
            true,
        );
    }
}
