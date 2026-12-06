<?php

return [

    'default' => env('FILESYSTEM_DISK', 'local'),

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

        'b2' => [
            'driver' => 's3',
            'key' => env('B2_ACCESS_KEY_ID'),
            'secret' => env('B2_SECRET_ACCESS_KEY'),
            'region' => env('B2_REGION'),
            'bucket' => env('B2_BUCKET'),
            'endpoint' => env('B2_ENDPOINT'),
            'url' => env('B2_URL'),
            'use_path_style_endpoint' => (bool) env('B2_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => (bool) env('B2_THROW', true),
            'report' => false,
            'options' => [
                'http' => [
                    'connect_timeout' => (int) env('B2_CONNECT_TIMEOUT', 10),
                    'timeout' => (int) env('B2_TIMEOUT', 120),
                ],
            ],
        ],

        'filebase' => [
            'driver' => 's3',
            'key' => env('FILEBASE_ACCESS_KEY_ID', env('FILEBASE_ACCESS_KEY')),
            'secret' => env('FILEBASE_SECRET_ACCESS_KEY', env('FILEBASE_SECRET_KEY')),
            'region' => env('FILEBASE_REGION', 'us-east-1'),
            'bucket' => env('FILEBASE_BUCKET'),
            'endpoint' => env('FILEBASE_ENDPOINT', 'https://s3.filebase.com'),
            'url' => env('FILEBASE_URL'),
            'use_path_style_endpoint' => (bool) env('FILEBASE_USE_PATH_STYLE_ENDPOINT', true),
            'throw' => (bool) env('FILEBASE_THROW', true),
            'report' => false,
            'options' => [
                'http' => [
                    'connect_timeout' => (int) env('FILEBASE_CONNECT_TIMEOUT', 10),
                    'timeout' => (int) env('FILEBASE_TIMEOUT', 120),
                ],
            ],
        ],
    ],

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
