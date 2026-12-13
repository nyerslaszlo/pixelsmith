<?php

return [
    'base_url' => env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev/v1'),
    'pricing_cache_seconds' => env('PIXELFORGE_PRICING_CACHE_SECONDS', 60),
    'http' => [
        'connect_timeout' => 3,
        'timeout' => 5,
    ],
    'limits' => [
        'quotes_per_user_per_minute' => 60,
    ],
];
