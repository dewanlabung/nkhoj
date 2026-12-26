<?php

return [
    'name'            => env('APP_NAME', 'nkhoj'),

    // Seconds a public page is reused for signed-out visitors; 0 switches it off.
    'page_cache_seconds' => (int) env('PAGE_CACHE_SECONDS', 120),
    'env'             => env('APP_ENV', 'production'),
    'debug'           => (bool) env('APP_DEBUG', false),
    'url'             => env('APP_URL', 'http://localhost'),
    'timezone'        => 'Asia/Kathmandu',
    'locale'          => env('APP_LOCALE', 'en'),
    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),
    'faker_locale'    => env('APP_FAKER_LOCALE', 'en_US'),
    'cipher'      => 'AES-256-CBC',
    'key'         => env('APP_KEY'),
    'previous_keys' => array_filter(explode(',', env('APP_PREVIOUS_KEYS', ''))),
    'maintenance'    => ['driver' => 'file'],
    'deploy_secret'  => env('DEPLOY_SECRET', ''),
];
