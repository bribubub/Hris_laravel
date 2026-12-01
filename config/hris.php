<?php

return [

    'pii' => [
        'encryption_key' => env('PII_ENCRYPTION_KEY'),
        'hash_pepper' => env('PII_HASH_PEPPER'),
    ],

    'security' => [
        'max_login_attempts' => (int) env('HRIS_MAX_LOGIN_ATTEMPTS', 5),
        'login_decay_seconds' => (int) env('HRIS_LOGIN_DECAY_SECONDS', 300),
        'signed_url_ttl_minutes' => (int) env('HRIS_SIGNED_URL_TTL_MINUTES', 5),
    ],

];
