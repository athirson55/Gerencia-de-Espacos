<?php

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    // Endereços do front, separados por vírgula, no .env (FRONTEND_URL)
    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', env('FRONTEND_URL', 'http://localhost:5173'))
    ))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['Content-Disposition'],   // o front lê o nome do arquivo do CSV
    'max_age' => 600,
    'supports_credentials' => false,                // usamos token Bearer, não cookie
];