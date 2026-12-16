<?php

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie', 'storage/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_values(array_filter([
        'https://mediva.my.id',
        'https://www.mediva.my.id',
        env('FRONTEND_URL'),
        'http://localhost:5173',
        'http://127.0.0.1:5173',
        'http://localhost:5174',
        'http://127.0.0.1:5174',
        'http://localhost:3000',
        'http://127.0.0.1:3000',
    ])),
    'allowed_origins_patterns' => [
        '#^https://[a-z0-9-]+\.vercel\.app$#',
        '#^http://localhost:\d+$#',
        '#^http://127\.0\.0\.1:\d+$#',
    ],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],

    'max_age' => 0,
    'supports_credentials' => true,

];
