<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | SPA (Next.js) on localhost:3000 talks to API on localhost:8000.
    | Prefer same-origin proxy on the Front (NEXT_PUBLIC_API_BASE_URL=/api/v1)
    | so browsers skip preflight entirely. max_age still helps when origin differs.
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env(
            'CORS_ALLOWED_ORIGINS',
            'http://localhost:3000,http://127.0.0.1:3000'
        ))
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => [
        'Accept',
        'Authorization',
        'Content-Type',
        'X-Requested-With',
        'X-Tenant-ID',
        'X-XSRF-TOKEN',
    ],

    'exposed_headers' => [],

    // Browser may cache successful OPTIONS for this many seconds (was 0 = every call preflights).
    'max_age' => 86400,

    // Bearer token SPA — no cookie credentials required for API calls
    'supports_credentials' => false,

];
