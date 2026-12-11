<?php

declare(strict_types=1);

return [
    // Leave MAIL_HOST blank to use PHP's mail() function.
    'host' => env('MAIL_HOST', ''),
    'port' => env_int('MAIL_PORT', 587),
    'username' => env('MAIL_USERNAME', ''),
    'password' => env('MAIL_PASSWORD', ''),
    // tls (STARTTLS), ssl (implicit TLS) or none
    'encryption' => env('MAIL_ENCRYPTION', 'tls'),
    'from_address' => env('MAIL_FROM_ADDRESS', 'clicktrack@example.com'),
    'from_name' => env('MAIL_FROM_NAME', 'Clicktrack'),
];
