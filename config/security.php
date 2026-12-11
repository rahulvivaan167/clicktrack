<?php

declare(strict_types=1);

return [
    // Requests per minute, per check, from one IP.
    'ping_rate_limit' => env_int('RATE_LIMIT_PINGS', 60),
    // Requests per minute, per API key.
    'api_rate_limit' => env_int('RATE_LIMIT_API', 240),
    'csrf_ttl' => 7200,
    'login_rate_limit' => 10,
    'login_window_seconds' => 900,
    'min_password_length' => 10,
];
