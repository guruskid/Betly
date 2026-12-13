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
    'provider' => env('FOOTBALL_PROVIDER', 'football-data-org'),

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
    'api_football_days_forward' => (int) env('API_FOOTBALL_DAYS_FORWARD', 14),

    // Credential for the active provider, used by UI status badges.
    'active_key' => match (env('FOOTBALL_PROVIDER', 'football-data-org')) {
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
