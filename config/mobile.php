<?php

return [
    'access_token_ttl_days' => (int) env('MOBILE_ACCESS_TOKEN_TTL_DAYS', 30),
    'max_access_tokens' => (int) env('MOBILE_MAX_ACCESS_TOKENS', 10),
    'challenge_ttl_minutes' => (int) env('MOBILE_AUTH_CHALLENGE_TTL_MINUTES', 5),
    'fixture_limit' => (int) env('MOBILE_FIXTURE_LIMIT', 50),
    'history_limit' => (int) env('MOBILE_HISTORY_LIMIT', 100),
];
