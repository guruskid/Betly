<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Football data provider
    |--------------------------------------------------------------------------
    |
    | football-data.org is the default driver: it gives complete, consistent
    | fixture/result records for the major leagues and the Champions League on
    | its free tier, which produces cleaner training labels than the public
    | TheSportsDB feed. Historical model training also uses the richer
    | Football-Data.co.uk CSV dataset, including closing odds.
    |
    | Set FOOTBALL_PROVIDER=thesportsdb or api-football to use another driver.
    | When no key is present the platform runs in demo mode using the bundled
    | sample dataset so every workflow remains testable.
    |
    */
    'provider' => env('FOOTBALL_PROVIDER', 'sportapi'),

    // TheSportsDB driver
    'sportsdb_key' => env('THESPORTSDB_API_KEY'),
    'sportsdb_base_url' => env('THESPORTSDB_BASE_URL', 'https://www.thesportsdb.com/api/v1/json'),

    /*
    |--------------------------------------------------------------------------
    | Prediction cut-off
    |--------------------------------------------------------------------------
    |
    | Fixtures drop off the prediction lists this many minutes before kick-off.
    | Building a slip takes time, and a pick that locks while the user is still
    | assembling it is a dead selection. The same window guards the add and
    | booking endpoints, so a stale page cannot add a match that is about to
    | start.
    |
    */
    'prediction_cutoff_minutes' => (int) env('PREDICTION_CUTOFF_MINUTES', 5),

    // API-Football driver (legacy)
    'api_key' => env('API_FOOTBALL_KEY'),
    'base_url' => env('API_FOOTBALL_BASE_URL', 'https://v3.football.api-sports.io'),

    // SportAPI stays the primary fixture/result feed. API-Football runs
    // alongside it and fills competitions the primary feed does not publish
    // (plus historical training data), so both paid subscriptions are used.
    //
    // The key is the API-Football league id. "name" is the Betly league the
    // fixtures belong to, so the supplement feed attaches to a competition the
    // primary provider already created instead of duplicating it.
    'api_football_leagues' => [
        39 => ['name' => 'Premier League', 'country' => 'England'],
        283 => ['name' => 'Romanian Liga I', 'country' => 'Romania'],
        284 => ['name' => 'Romanian Liga II', 'country' => 'Romania'],
        383 => ['name' => 'Israeli Premier League', 'country' => 'Israel'],
        292 => ['name' => 'K League 1', 'country' => 'South Korea'],
        293 => ['name' => 'K League 2', 'country' => 'South Korea'],
        233 => ['name' => 'Egyptian Premier League', 'country' => 'Egypt'],
        301 => ['name' => 'UAE Pro League', 'country' => 'United Arab Emirates'],
        305 => ['name' => 'Qatar Stars League', 'country' => 'Qatar'],
        71 => ['name' => 'Brazilian Serie A', 'country' => 'Brazil'],
        72 => ['name' => 'Brazilian Serie B', 'country' => 'Brazil'],
        265 => ['name' => 'Chilean Primera Division', 'country' => 'Chile'],
        268 => ['name' => 'Uruguayan Primera Division', 'country' => 'Uruguay'],
        239 => ['name' => 'Colombian Primera A', 'country' => 'Colombia'],
        240 => ['name' => 'Colombian Primera B', 'country' => 'Colombia'],
        41 => ['name' => 'EFL League One', 'country' => 'England'],
        42 => ['name' => 'EFL League Two', 'country' => 'England'],
        95 => ['name' => 'Portuguese Segunda Liga', 'country' => 'Portugal'],
        119 => ['name' => 'Danish Superliga', 'country' => 'Denmark'],
        218 => ['name' => 'Austrian Bundesliga', 'country' => 'Austria'],
        113 => ['name' => 'Swedish Allsvenskan', 'country' => 'Sweden'],
        235 => ['name' => 'Russian Premier League', 'country' => 'Russia'],
        399 => ['name' => 'Nigerian Premier League', 'country' => 'Nigeria'],
        197 => ['name' => 'Greek Super League', 'country' => 'Greece'],
        199 => ['name' => 'Greek Cup', 'country' => 'Greece'],
        200 => ['name' => 'Botola Pro', 'country' => 'Morocco'],
        206 => ['name' => 'Türkiye Kupası', 'country' => 'Türkiye'],
        296 => ['name' => 'Thai League 1', 'country' => 'Thailand'],
        310 => ['name' => 'Superliga Albania', 'country' => 'Albania'],
        567 => ['name' => 'Ligi kuu Bara Tanzania', 'country' => 'Tanzania'],
        720 => ['name' => 'Emir Cup Kuwait', 'country' => 'Kuwait'],
        135 => ['name' => 'Serie A', 'country' => 'Italy'],
        140 => ['name' => 'La Liga', 'country' => 'Spain'],
        61 => ['name' => 'Ligue 1', 'country' => 'France'],
        78 => ['name' => 'Bundesliga', 'country' => 'Germany'],
        88 => ['name' => 'Eredivisie', 'country' => 'Netherlands'],
        94 => ['name' => 'Primeira Liga', 'country' => 'Portugal'],
        144 => ['name' => 'Jupiler Pro League', 'country' => 'Belgium'],
        203 => ['name' => 'Süper Lig', 'country' => 'Türkiye'],
        2 => ['name' => 'UEFA Champions League', 'country' => 'World'],
        3 => ['name' => 'UEFA Europa League', 'country' => 'World'],
        848 => ['name' => 'UEFA Conference League', 'country' => 'World'],
        274 => ['name' => 'Liga 1 Indonesia', 'country' => 'Indonesia'],
        340 => ['name' => 'V.League 1', 'country' => 'Vietnam'],
        398 => ['name' => 'Bangladesh Premier League', 'country' => 'Bangladesh'],
        297 => ['name' => 'Thai League 2', 'country' => 'Thailand'],
        111 => ['name' => 'FAW Championship', 'country' => 'Wales'],
        407 => ['name' => 'NIFL Championship', 'country' => 'Northern Ireland'],
        186 => ['name' => 'Ligue 1 Algeria', 'country' => 'Algeria'],
        202 => ['name' => 'Ligue 1 Tunisia', 'country' => 'Tunisia'],
        187 => ['name' => 'Ligue 2 Algeria', 'country' => 'Algeria'],
        303 => ['name' => 'UAE Division 1', 'country' => 'United Arab Emirates'],
        290 => ['name' => 'Persian Gulf Pro League', 'country' => 'Iran'],
        542 => ['name' => 'Iraqi League', 'country' => 'Iraq'],
        887 => ['name' => 'Second League', 'country' => 'Egypt'],
        384 => ['name' => 'State Cup', 'country' => 'Israel'],
        309 => ['name' => 'Saudi Division 2', 'country' => 'Saudi Arabia'],
        418 => ['name' => 'Azerbaijan First Division', 'country' => 'Azerbaijan'],
        888 => ['name' => 'Second League Group B', 'country' => 'Egypt'],
        889 => ['name' => 'Second League Group C', 'country' => 'Egypt'],
        1218 => ['name' => 'UAE Pro League U23', 'country' => 'United Arab Emirates'],
        322 => ['name' => 'Jamaica Premier League', 'country' => 'Jamaica'],
        387 => ['name' => 'Jordan League', 'country' => 'Jordan'],
        405 => ['name' => 'Rwanda Premier League', 'country' => 'Rwanda'],
        // Saudi competitions: SportAPI supplies the league, while API-Football
        // fills the Super Cup and King's Cup which the primary feed omits.
        307 => ['name' => 'Saudi Arabian League', 'country' => 'Saudi Arabia'],
        504 => ['name' => "Saudi King's Cup", 'country' => 'Saudi Arabia'],
        826 => ['name' => 'Saudi Super Cup', 'country' => 'Saudi Arabia'],
        // Competitions the primary feed already lists. They stay in the map so
        // historical results land in the same league records for model training.
        207 => ['name' => 'Swiss Super League', 'country' => 'Switzerland'],
        208 => ['name' => 'Swiss Challenge League', 'country' => 'Switzerland'],
        106 => ['name' => 'Polish Ekstraklasa', 'country' => 'Poland'],
        107 => ['name' => 'Polish I Liga', 'country' => 'Poland'],
        345 => ['name' => 'Czech First League', 'country' => 'Czechia'],
        210 => ['name' => 'Croatia Prva HNL', 'country' => 'Croatia'],
        333 => ['name' => 'Ukraine Premier League', 'country' => 'Ukraine'],
        286 => ['name' => 'Serbian Super Liga', 'country' => 'Serbia'],
    ],
    'api_football_season' => (int) env('API_FOOTBALL_SEASON', 2026),
    // How many days of fixtures the supplement feed keeps warm around today.
    'api_football_days_back' => (int) env('API_FOOTBALL_DAYS_BACK', 1),
    'api_football_days_forward' => (int) env('API_FOOTBALL_DAYS_FORWARD', 28),

    // Credential for the active provider, used by UI status badges.
    'active_key' => match (env('FOOTBALL_PROVIDER', 'sportapi')) {
        'api-football' => env('API_FOOTBALL_KEY'),
        'thesportsdb' => env('THESPORTSDB_API_KEY'),
        'sportapi' => env('SPORTAPI_KEY'),
        default => env('FOOTBALL_DATA_ORG_KEY'),
    },

    'data_org_key' => env('FOOTBALL_DATA_ORG_KEY'),
    'data_org_base_url' => env('FOOTBALL_DATA_ORG_BASE_URL', 'https://api.football-data.org/v4'),

    // SportAPI enrichment (confirmed lineups and detailed match statistics).
    // It is optional: without a key the lineup features stay unavailable and
    // the model keeps using the existing statistical fallbacks.
    'sportapi_key' => env('SPORTAPI_KEY'),
    'sportapi_base_url' => env('SPORTAPI_BASE_URL', 'https://sportapi.ai/api'),
    'sportapi_timeout' => (int) env('SPORTAPI_TIMEOUT', 15),
    'sportapi_cache_ttl' => (int) env('SPORTAPI_CACHE_TTL', 600),

    'timeout' => (int) env('FOOTBALL_API_TIMEOUT', 15),
    'retry_times' => (int) env('FOOTBALL_API_RETRY_TIMES', 2),
    'cache_ttl' => (int) env('FOOTBALL_CACHE_TTL', 900),
    'season' => (int) env('FOOTBALL_SEASON', 2026),

    'demo_seed' => (bool) env('FOOTBALL_DEMO_SEED', true),

    /*
    | Leagues are discovered from the provider, but these IDs are prioritised
    | on the home page and in filters. Keys match FOOTBALL_PROVIDER.
    */
    'priority_leagues' => [
        'thesportsdb' => [
            4328, // English Premier League
            4335, // Spanish La Liga
            4332, // Italian Serie A
            4331, // German Bundesliga
            4334, // French Ligue 1
            4480, // UEFA Champions League
            4481, // UEFA Europa League
            4329, // English Championship
        ],
        'api-football' => [
            39, 140, 135, 78, 61, 2, 3, 848,
        ],
        'sportapi' => [
            'sportapi:24', 'sportapi:1', 'sportapi:3', 'sportapi:4', 'sportapi:5',
            'sportapi:18', 'sportapi:53', 'sportapi:8', 'sportapi:11',
        ],
        'football-data-org' => [
            'PL', 'PD', 'SA', 'BL1', 'FL1', 'CL', 'ELC', 'DED', 'PPL',
        ],
    ],
];
