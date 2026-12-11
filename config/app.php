<?php

declare(strict_types=1);

return [
    'name' => env('APP_NAME', 'Clicktrack'),
    'env' => env('APP_ENV', 'production'),
    'debug' => env_bool('APP_DEBUG', false),
    'url' => rtrim((string) env('APP_URL', 'http://localhost:8080'), '/'),

    // Display time zone for the dashboard. Data is always stored in UTC.
    'timezone' => env('APP_TIMEZONE', 'UTC'),

    'key' => env('APP_KEY', ''),
    'session_name' => env('SESSION_NAME', 'clicktrack_session'),
    'session_secure' => env_bool('SESSION_SECURE', false),
    'trust_proxy' => env_bool('TRUST_PROXY', false),

    // Pings
    'max_ping_body_bytes' => env_int('MAX_PING_BODY_BYTES', 10240),
    'default_grace_seconds' => env_int('DEFAULT_GRACE_SECONDS', 300),

    // Housekeeping
    'retention_days' => env_int('RETENTION_DAYS', 90),
    'worker_sleep' => env_int('WORKER_SLEEP', 15),

    // Outgoing alert requests
    'http_timeout' => env_int('HTTP_TIMEOUT', 10),
    'http_user_agent' => env('HTTP_USER_AGENT', 'Clicktrack/1.0'),
    'allow_private_targets' => env_bool('ALLOW_PRIVATE_TARGETS', false),
    'notification_max_attempts' => env_int('NOTIFICATION_MAX_ATTEMPTS', 5),
];
