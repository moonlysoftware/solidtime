<?php

declare(strict_types=1);

return [
    'gateway' => [
        'url' => env('GATEWAY_URL', 'https://gateway.moonly.ai/v1'),
        'key' => env('GATEWAY_API_KEY'),
        'embedding_model' => env('GATEWAY_EMBEDDING_MODEL', 'qwen3-embedding-8b'),
        // Own queue, so that indexing many entries after an import does not delay emails and imports
        'queue' => env('GATEWAY_QUEUE', 'embeddings'),
    ],

    'google_calendar' => [
        'client_id' => env('GOOGLE_CALENDAR_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET'),
        // Defaults to the callback route on APP_URL
        'redirect_uri' => env('GOOGLE_CALENDAR_REDIRECT_URI'),
    ],

    'gotenberg' => [
        'url' => env('GOTENBERG_URL'),
        'basic_auth_username' => env('GOTENBERG_BASIC_AUTH_USERNAME'),
        'basic_auth_password' => env('GOTENBERG_BASIC_AUTH_PASSWORD'),
    ],
];
