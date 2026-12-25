<?php

return [
    /*
    | Markets available on the free tier. Everything else is premium.
    */
    'free_markets' => [
        'match_result',
        'double_chance',
        'btts',
    ],

    /*
    | Display names used by the settled history archive. History rows keep a
    | market name snapshot, so the public archive can be filtered by these even
    | when the original market record no longer exists.
    */
    'free_market_names' => [
        'Match Result',
        'Double Chance',
        'Both Teams To Score',
    ],

    /*
    | Markets shown as a locked preview to free users.
    */
    'preview_markets' => [
        'correct_score',
        'htft',
        'over_under_3_5',
        'corners_over_under',
        'cards_over_under',
    ],

    'free_builder_limit' => 3,

    /*
    | Auto-pick presets and the maximum target total odds each plan can ask
    | the builder to build. Free accounts get the 2-odds target; Pro unlocks
    | the 5, 10 and 20 targets and up to 20 selections.
    */
    'auto_pick_presets' => [2, 5, 10, 20],
    'auto_pick_free_max_target' => 3.0,
    'auto_pick_premium_max_target' => 50.0,

    /*
    |--------------------------------------------------------------------------
    | Analyzer trial
    |--------------------------------------------------------------------------
    |
    | Free accounts get a short, time-limited Analyzer trial. The trial starts
    | on the first successful analyzer submission and is tied to the account so
    | it cannot be reset by simply reloading the page.
    |
    */
    'analyzer_trial_days' => (int) env('ANALYZER_TRIAL_DAYS', 3),
    'analyzer_trial_requires_verified_email' => (bool) env('ANALYZER_TRIAL_REQUIRES_VERIFIED_EMAIL', true),

    'paystack' => [
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
    ],

    'bachs' => [
        'secret_key' => env('BACHS_SECRET_KEY'),
        'webhook_secret' => env('BACHS_WEBHOOK_SECRET'),
        'sandbox_email' => env('BACHS_SANDBOX_EMAIL', 'sandbox@betly.app'),
        'base_url' => env('BACHS_BASE_URL', 'https://api.bachs.io'),
    ],
];
