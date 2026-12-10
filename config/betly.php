<?php

return [
    /*
    |--------------------------------------------------------------------------
    | AI prediction engine
    |--------------------------------------------------------------------------
    |
    | Laravel delegates probability modelling to the versioned Python/FastAPI
    | service in /ai-engine. The engine returns fully consistent market
    | probabilities and an explicit experimental flag when its calibration
    | sample is below the required threshold.
    |
    */
    'engine_url' => env('AI_ENGINE_URL', 'http://127.0.0.1:8100'),
    'engine_timeout' => (int) env('AI_ENGINE_TIMEOUT', 20),
    'enabled' => (bool) env('AI_ENGINE_ENABLED', true),
    'minimum_training_samples' => (int) env('AI_MIN_TRAINING_SAMPLES', 300),
    'experimental_notice' => 'Experimental model: probabilities are statistical estimates, not guarantees. Confirm line-ups and team news before betting.',

    'confidence' => [
        'high' => (float) env('AI_CONFIDENCE_HIGH', 70),
        'medium' => (float) env('AI_CONFIDENCE_MEDIUM', 50),
    ],

    /*
    | Maximum number of fixtures to request from the engine in one batch.
    */
    'batch_size' => (int) env('AI_BATCH_SIZE', 12),

    /*
    | Bet9ja creates guest booking codes through its public sportsbook
    | endpoints. Disable to fall back to the manual transfer sheet.
    */
    'bet9ja_guest_booking' => (bool) env('BET9JA_GUEST_BOOKING', true),

    /*
    | BetKing lets guests book a coupon on its public endpoint, so Betly can
    | create a real code without credentials. Disable to fall back to the
    | manual transfer sheet if BetKing tightens access.
    */
    'betking_guest_booking' => (bool) env('BETKING_GUEST_BOOKING', true),
    'betking_stake' => (int) env('BETKING_STAKE', 150),

    /*
    | SportyBet's betslip "Book Bet" button creates a share code as a guest
    | through its public endpoint, so Betly can create a real code without
    | credentials either.
    */
    'sportybet_guest_booking' => (bool) env('SPORTYBET_GUEST_BOOKING', true),
];
