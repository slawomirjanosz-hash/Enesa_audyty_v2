<?php

return [
    'document_disk' => env('ORDERS_DOCUMENT_DISK', 'local'),
    'profile' => env('ENESA_WORKSPACE_PROFILE', 'general'),
    'ai' => [
        'provider' => env('ORDERS_AI_PROVIDER', 'anthropic'),
        'model' => env('ORDERS_AI_MODEL', 'claude-haiku-4-5-20251001'),
        'api_key' => env('ORDERS_AI_API_KEY'),
    ],
    'real_mail' => env('ORDERS_REAL_MAIL', false),
];
