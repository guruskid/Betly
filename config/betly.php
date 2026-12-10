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

];
