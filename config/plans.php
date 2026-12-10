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

    'paystack' => [
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
    ],

    'bachs' => [
        'secret_key' => env('BACHS_SECRET_KEY'),
        'base_url' => env('BACHS_BASE_URL', 'https://api.bachs.io'),
    ],
];
