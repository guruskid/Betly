<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'betly_ai' => [
        'url' => env('AI_ENGINE_URL', 'http://127.0.0.1:8100'),
        'timeout' => (int) env('AI_ENGINE_TIMEOUT', 20),
        'enabled' => (bool) env('AI_ENGINE_ENABLED', true),
        'train_token' => env('AI_ENGINE_TRAIN_TOKEN'),
    ],

    'webpush' => [
        'subject' => env('VAPID_SUBJECT', 'mailto:admin@betly.test'),
        'vapid_public_key' => env('VAPID_PUBLIC_KEY'),
        'vapid_private_key' => env('VAPID_PRIVATE_KEY'),
    ],

    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID'),
        'credentials_path' => env('FIREBASE_CREDENTIALS_PATH', storage_path('app/firebase/service-account.json')),
        'credentials_json' => env('FIREBASE_CREDENTIALS_JSON'),
        'timeout' => (int) env('FIREBASE_TIMEOUT', 10),
    ],

];
