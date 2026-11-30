<?php

return [
    'access_ttl' => (int) env('JWT_ACCESS_TTL', 15),
    'refresh_ttl' => (int) env('JWT_REFRESH_TTL', 10080),
    'idle_timeout' => (int) env('JWT_IDLE_TIMEOUT', 30),
    'absolute_timeout' => (int) env('JWT_ABSOLUTE_TIMEOUT', 480),
    'issuer' => rtrim((string) env('APP_URL', 'http://localhost'), '/'),
    'audience' => (string) env('APP_NAME', 'laravel'),
    'access_cookie' => 'jwt_access',
    'refresh_cookie' => 'jwt_refresh',
    'cookie_path' => '/',
    'cookie_secure' => env('JWT_COOKIE_SECURE', env('APP_ENV') === 'production'),
    'cookie_same_site' => env('JWT_COOKIE_SAME_SITE', 'lax'),
];
