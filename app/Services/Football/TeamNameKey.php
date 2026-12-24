<?php

namespace App\Services\Football;

use Illuminate\Support\Str;

/**
 * Builds a provider-independent identity key for a club name.
 *
 * Different feeds call the same club "Sutton", "Sutton United" or "Sutton Utd".
 * Removing legal forms ("FC", "SC"), filler words ("de", "of") and honorifics
 * ("St.") while allowing a provider to add the city or a descriptive word
 * ("CD Marathon San Pedro Sula", "Real Zaragoza") gives those names the same
 * key without merging genuinely different clubs ("Manchester United" vs
 * "Manchester City"). Reserve, youth and women's markers are never ignored.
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
        'dsc', 'ogc', 'olympique', 'sfc', 'acs', 'fcm', 'pfc', 'cd', 'sd', 'sl', 'rfc', 'az',
        'cs', 'co', 'asc', 'afk', 'csd', 'mc', 'football', 'fotbal', 'kf',
    ];

    /**
     * Prefixes a provider may spell out or abbreviate, and may drop entirely.
     *
     * SportyBet lists "Union Gilloise" while other feeds say "Union St.
     * Gilloise"; the honorific is not part of the club identity.
     *
     * @var array<int, string>
     */
    public const HONORIFIC_TOKENS = ['st', 'saint', 'sainte', 'sankt', 'sint'];

    /**
     * Bridging words that do not identify a club.
     *
     * "Colon de Santa Fe" and "Colon Santa Fe" are the same club, and French
     * names elide the article ("St Ouen l'Aumone"). Single letters left over
     * from initials ("L.R. Vicenza") are dropped as well.
     *
     * @var array<int, string>
     */
    public const FILLER_TOKENS = [
        'de', 'del', 'do', 'da', 'dos', 'das', 'di', 'du', 'of', 'the', 'la', 'le', 'les', 'l', 'r',
        'en', 'd', 'y', 'and',
    ];

    /**
     * Tokens that mark a reserve, youth or women's side.
     *
     * A fixture for the senior club must never resolve to "Benfica", "Burnley
     * U21" or "Chelsea W".
     *
     * @var array<int, string>
     */
    public const QUALIFIER_TOKENS = ['ii', 'iii', 'iv', 'b', 'u17', 'u18', 'u19', 'u20', 'u21', 'u22', 'u23', 'w'];

    /**
     * Name pairs that look like the same club but are different teams.
     *
     * "Dundee" and "Dundee United" both play in the Scottish Premiership, and
     * "Oxford" is Oxford United while "Oxford City" is a separate club. The
     * containment rule would otherwise fold them together.
     *
     * @var array<int, array{0: string, 1: string}>
     */
    /**
     * Leading words that describe many clubs ("Real", "Atletico") and so
     * cannot identify one on their own. A one-word name made only of these
     * must not borrow the history of every longer name that starts with it.
     *
     * @var array<int, string>
     */
    private const GENERIC_PREFIX_TOKENS = [
        'real', 'atletico', 'athletic', 'sporting', 'union', 'deportivo',
        'racing', 'inter', 'olympique',
    ];

    public const DISTINCT_PAIRS = [
        ['dundee', 'dundee united'],
        ['oxford', 'oxford city'],
        ['bristol city', 'bristol rovers'],
        ['milan', 'inter milan'],
        ['madrid', 'atletico madrid'],
        ['madrid', 'real madrid'],
        ['barcelona', 'barcelona sc'],
        ['tirana', 'dinamo tirana'],
        ['al ittihad', 'al ittihad alexandria'],
        ['future', 'modern sport'],
    ];

    /**
     * Multi-word names a provider spells out while another abbreviates.
     *
     * Applied to the normalised string before legal/filler tokens are removed,
     * so phrases may include words such as "FC" or "de".
     *
     * @var array<string, string>
     */
    private const PHRASE_ALIASES = [
        'rsc anderlecht futures' => 'anderlecht ii',
        'brighton and hove albion' => 'brighton',
        'jeugd kaa gent b' => 'kaa gent ii',
        'valencia cf mestalla' => 'valencia ii',
        'al mokawloon al arab' => 'mokawloon',
        'marathon san pedro sula' => 'marathon',
        'universidad catolica del ecuador' => 'universidad catolica',
        'union sportive d abong mbang' => 'union abong mbang',
        'kampala capital city authority' => 'kcca',
        'metalac gornji milanovac' => 'metalac gm',
        'motagua tegucigalpa' => 'motagua',
        'inverness caledonian thistle' => 'inverness ct',
        'centre sportif de bamako' => 'cs bamako',
        'wolverhampton wanderers' => 'wolverhampton',
        'anderlecht futures' => 'anderlecht ii',
        'mohun bagan super giant' => 'mohun bagan',
        'real murcia imperial' => 'real murcia ii',
        'valencia mestalla' => 'valencia ii',
        'bnei yehuda tel aviv' => 'bnei yehuda',
        'acs champions arges' => 'arges pitesti',
        'champions arges' => 'arges pitesti',
        'acs champions fc arges' => 'arges pitesti',
        'real sociedad san sebastian b' => 'real sociedad ii',
        'sociedad san sebastian b' => 'real sociedad ii',
        'les genets d anglet' => 'anglet genets',
        'moghreb athletic de tetouan' => 'moghreb tetouan',
        'newcastle united jets' => 'newcastle jets',
        'kryvbas kriviy rih' => 'kryvbas kr',
        'villa dalme valle brembana' => 'villa valle',
        'puskas akademia fc felcsut' => 'puskas academy',
        'puskas akademia' => 'puskas academy',
        'epitsentr kamianets podilskyi' => 'epitsentr dunayivtsi',
        'istanbul bb' => 'basaksehir',
        'brighton hove albion' => 'brighton',
        'aviron bayonnais' => 'bayonne',
        'oud heverlee leuven' => 'oh leuven',
        'paris saint germain' => 'psg',
        'paris st germain' => 'psg',
        'royal antwerp' => 'antwerp',
        'club nxt' => 'club brugge ii',
        'kaa gent b' => 'kaa gent ii',
        'atk mohun bagan' => 'mohun bagan',
        'union touarga' => 'uts rabat',
        'ferencvarosi budapest' => 'ferencvarosi',
        'wkw eto fc gyor' => 'gyori eto',
        'wkw eto gyor' => 'gyori eto',
        'union sportive abong mbang' => 'union abong mbang',
        'pot iraklis' => 'iraklis',
        'obolon kyiv' => 'obolon brovar',
        'al ahli jeddah' => 'al ahli',
        'al ahli saudi' => 'al ahli',
        'al hilal saudi' => 'al hilal',
        'basketball lowen braunschweig' => 'basketball braunschweig',
        'syntainics mbc' => 'mitteldeutscher bc',
        'se melbourne phoenix' => 'south east melbourne phoenix',
        's e melbourne phoenix' => 'south east melbourne phoenix',
        'rs berkane' => 'renaissance berkane',
        'wydad temara' => 'widad temara',
        'cb malaga' => 'unicaja',
        'unicaja malaga' => 'unicaja',
        'bc juventus utena' => 'juventus',
        'cb 1939 canarias' => 'tenerife',
        'iberostar tenerife' => 'tenerife',
        'skyliners frankfurt' => 'frankfurt',
        'paris basketball' => 'paris',
        'arka gdynia' => 'gdynia',
        'kk crvena zvezda belgrade' => 'crvena zvezda',
        'crvena zvezda meridianbet' => 'crvena zvezda',
        'kk crvena zvezda' => 'crvena zvezda',
        'baskets bonn' => 'bonn',
        'ratiopharm ulm' => 'ulm',
        'tofas sk bursa' => 'tofas',
        'al sharqiya enppi' => 'enppi',
        'talaea el gaish' => 'el geish',
        'el mokawloon' => 'mokawloon',
        'grasshopper club zurich' => 'grasshoppers',
        'grasshopper zurich' => 'grasshoppers',
        'young boys bern' => 'young boys',
        'servette geneva' => 'servette',
        'servette chenois' => 'servette',
        'suez petrojet' => 'petrojet',
        'al taawoun' => 'al taawon',
        'al qadsiah' => 'al qadisiyah',
        'abo qair semads' => 'abu qair semad',
        'ghazl el mahallah' => 'ghazl el mehalla',
        'hadiya hossana' => 'hadiya hosaena',
        'nestos chrysoupoli' => 'nestos chrisoupolis',
        'maccabi bney reine' => 'maccabi bnei raina',
        'maccabi achi nazareth' => 'maccabi ahi nazareth',
        'hapoel be er sheva' => 'hapoel beer sheva',
        'ironi modi in' => 'ironi modiin',
        'uniao leiria' => 'leiria',
        'west ham united' => 'west ham',
        'volos nps' => 'volos nfc',
        'man utd' => 'manchester united',
        'man united' => 'manchester united',
        'man city' => 'manchester city',
        'nott m forest' => 'nottingham forest',
        'spurs' => 'tottenham',
        'qpr' => 'queens park rangers',
        'modern sport' => 'future',
        'juventus turin' => 'juventus',
        'hacken gothenburg' => 'hacken',
        'benfica lisbon' => 'benfica',
        'al ittihad alexandria club' => 'al ittihad',
        'al ittihad alexandria' => 'al ittihad',
        'fc dinamo city' => 'dinamo tirana',
        'dinamo city' => 'dinamo tirana',
        'kf tirana' => 'tirana',
        'modern sport fc' => 'future',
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
        'praha' => 'prague',
        'koege' => 'koge',
    ];

    /**
     * Single tokens whose meaning differs between providers.
     *
     * @var array<string, string>
     */
    private const TOKEN_ALIASES = [
        'wolves' => 'wolverhampton',
        'espanyol' => 'espanol',
        'mgladbach' => 'monchengladbach',
        'tai' => 'taee',
        'paksi' => 'paks',
        'qalah' => 'qala',
        'nairea' => 'nairyah',
        'truidense' => 'truiden',
        'zed' => 'masr',
        'airdrieonians' => 'airdrie',
        'grasshopper' => 'grasshoppers',
        'reserves' => 'u21',
        'reserve' => 'u21',
        'wfc' => 'w',
        'ladies' => 'w',
        'women' => 'w',
        'feminine' => 'w',
        'femenino' => 'w',
        'olympiacos' => 'olympiakos',
        'larissa' => 'larisa',
        'thessalonikis' => 'thessaloniki',
        'volos' => 'volou',
        'ordun' => 'ordon',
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
        $value = self::applyPhraseAliases($value);

        $tokens = array_values(array_filter(
            explode(' ', $value),
            fn (string $token): bool => $token !== ''
                && ! in_array($token, self::LEGAL_TOKENS, true)
                && ! in_array($token, self::HONORIFIC_TOKENS, true)
                && ! in_array($token, self::FILLER_TOKENS, true)
                && ! preg_match('/^[0-9]+$/', $token),
        ));

        return array_map(
            fn (string $token): string => self::TOKEN_ALIASES[$token]
                ?? self::TRANSLITERATIONS[$token]
                ?? ($token === 'utd' ? 'united' : $token),
            $tokens,
        );
    }

    public static function for(string $name): string
    {
        return implode(' ', self::tokens($name));
    }

    /**
     * Provider spellings worth trying in a database search query, including
     * reverse transliterations ("Cologne" → "Köln", "Munich" → "München").
     *
     * @return array<int, string>
     */
    public static function searchTokens(string $name): array
    {
        $tokens = self::tokens($name);
        $variants = $tokens;

        foreach (self::TRANSLITERATIONS as $foreign => $english) {
            if (in_array($english, $tokens, true)) {
                $variants[] = $foreign;
            }

            if (in_array($foreign, $tokens, true)) {
                $variants[] = $english;
            }
        }

        foreach (self::TOKEN_ALIASES as $alias => $canonical) {
            if (in_array($canonical, $tokens, true)) {
                $variants[] = $alias;
            }

            if (in_array($alias, $tokens, true)) {
                $variants[] = $canonical;
            }
        }

        return array_values(array_unique(array_filter(
            $variants,
            fn (string $token): bool => strlen($token) >= 3,
        )));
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
     * Conservative identity check for historical records.
     *
     * Feeds sometimes drop a leading part of a club name ("Sociedad" for
     * "Real Sociedad") while duplicate imports keep the full name. Only the
     * trailing part may be omitted so generic prefixes such as "Real" or
     * "Atletico" never pull in every club that uses them, and reserve or
     * women's markers still separate the sides.
     */
    public static function matchesHistorical(string $left, string $right): bool
    {
        $left = self::tokens($left);
        $right = self::tokens($right);

        if ($left === [] || $right === []) {
            return false;
        }

        if ($left === $right || self::sameTokens($left, $right)) {
            return true;
        }

        if (self::isDistinctPair($left, $right)) {
            return false;
        }

        [$shorter, $longer] = count($left) <= count($right) ? [$left, $right] : [$right, $left];

        if (count($shorter) === count($longer)) {
            return false;
        }

        $isSuffix = array_slice($longer, -count($shorter)) === $shorter;
        $isPrefix = array_slice($longer, 0, count($shorter)) === $shorter;

        if (! $isSuffix && ! $isPrefix) {
            return false;
        }

        if ($isPrefix
            && count($shorter) === 1
            && in_array($shorter[0], self::GENERIC_PREFIX_TOKENS, true)) {
            return false;
        }

        $extra = $isSuffix
            ? array_slice($longer, 0, count($longer) - count($shorter))
            : array_slice($longer, count($shorter));

        return array_intersect($shorter, self::QUALIFIER_TOKENS) === []
            && array_intersect($extra, self::QUALIFIER_TOKENS) === [];
    }

    /**
     * @param  array<int, string>  $left
     * @param  array<int, string>  $right
     */
    private static function isDistinctPair(array $left, array $right): bool
    {
        $leftKey = implode(' ', $left);
        $rightKey = implode(' ', $right);

        foreach (self::DISTINCT_PAIRS as [$first, $second]) {
            $firstKey = self::for($first);
            $secondKey = self::for($second);

            if (($leftKey === $firstKey && $rightKey === $secondKey)
                || ($leftKey === $secondKey && $rightKey === $firstKey)) {
                return true;
            }
        }

        return false;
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

        if ($left === $right || self::sameTokens($left, $right)) {
            return true;
        }

        // Apostrophes and missing spacing split the same club differently
        // ("Modi'in" vs "Modiin", "Van Spor" vs "Vanspor").
        if (implode('', $left) === implode('', $right)) {
            return true;
        }

        [$shorter, $longer] = count($left) <= count($right) ? [$left, $right] : [$right, $left];

        // A provider may put the city before or after the club ("Real
        // Zaragoza" vs "Zaragoza", "Sampdoria Genoa" vs "Sampdoria"), but the
        // shared tokens must stay together so that "Manchester United" and
        // "Manchester City" remain different clubs.
        $isPrefix = array_slice($longer, 0, count($shorter)) === $shorter;
        $isSuffix = array_slice($longer, -count($shorter)) === $shorter;

        if (! $isPrefix && ! $isSuffix) {
            return false;
        }

        $extra = $isPrefix
            ? array_slice($longer, count($shorter))
            : array_slice($longer, 0, count($longer) - count($shorter));

        if (array_intersect($extra, self::QUALIFIER_TOKENS) !== []) {
            return false;
        }

        return ! in_array(
            [implode(' ', $shorter), implode(' ', $longer)],
            self::DISTINCT_PAIRS,
            true,
        );
    }

    private static function applyPhraseAliases(string $value): string
    {
        /** @var array<string, string>|null $phrases */
        static $phrases = null;

        if ($phrases === null) {
            $phrases = self::PHRASE_ALIASES;
            uksort($phrases, fn (string $left, string $right): int => strlen($right) <=> strlen($left));
        }

        foreach ($phrases as $phrase => $replacement) {
            $value = preg_replace('/\b'.preg_quote($phrase, '/').'\b/', $replacement, $value) ?? $value;
        }

        return $value;
    }

    /**
     * @param  array<int, string>  $left
     * @param  array<int, string>  $right
     */
    private static function sameTokens(array $left, array $right): bool
    {
        if (count($left) !== count($right)) {
            return false;
        }

        foreach ($left as $index => $token) {
            if ($token === $right[$index]) {
                continue;
            }

            if (! self::pluralEquivalent($token, $right[$index])) {
                return false;
            }
        }

        return true;
    }

    private static function pluralEquivalent(string $left, string $right): bool
    {
        return strlen($left) >= 4
            && strlen($right) >= 4
            && rtrim($left, 's') === rtrim($right, 's');
    }
}
