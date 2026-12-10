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

    // API-Football driver (legacy)
    'api_key' => env('API_FOOTBALL_KEY'),
    'base_url' => env('API_FOOTBALL_BASE_URL', 'https://v3.football.api-sports.io'),

    // Credential for the active provider, used by UI status badges.
    'active_key' => match (env('FOOTBALL_PROVIDER', 'football-data-org')) {
        'api-football' => env('API_FOOTBALL_KEY'),
        'thesportsdb' => env('THESPORTSDB_API_KEY'),
        default => env('FOOTBALL_DATA_ORG_KEY'),
    },

    'data_org_key' => env('FOOTBALL_DATA_ORG_KEY'),
    'data_org_base_url' => env('FOOTBALL_DATA_ORG_BASE_URL', 'https://api.football-data.org/v4'),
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
        'football-data-org' => [
            'PL', 'PD', 'SA', 'BL1', 'FL1', 'CL', 'ELC', 'DED', 'PPL',
        ],
    ],
];
