<?php

return [
    'base_url' => env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev/v1'),
    'api_key' => env('PIXELFORGE_API_KEY'),
    'webhook_secret' => env('PIXELFORGE_WEBHOOK_SECRET'),
    'webhook_tolerance_seconds' => 300,
    'pricing_cache_seconds' => env('PIXELFORGE_PRICING_CACHE_SECONDS', 60),
    'usage_cache_seconds' => env('PIXELFORGE_USAGE_CACHE_SECONDS', 60),
    'quote_ttl_seconds' => 600,
    'http' => [
        'connect_timeout' => 3,
        'timeout' => 5,
    ],
    'retries' => [
        'maximum_attempts' => env('PIXELFORGE_SUBMISSION_MAX_ATTEMPTS', 5),
        'backoff_seconds' => env('PIXELFORGE_SUBMISSION_BACKOFF_SECONDS', 5),
    ],
    'reconciliation' => [
        'initial_delay_seconds' => 10,
        'second_delay_seconds' => 30,
        'interval_seconds' => 60,
        'jitter_seconds' => 5,
        'stalled_after_seconds' => 300,
    ],
    'limits' => [
        'quotes_per_user_per_minute' => 60,
        'reference_images_per_generation' => 4,
        'submissions_per_user_per_minute' => 10,
        'submissions_per_application_per_minute' => 30,
        'active_per_user' => 2,
        'active_per_application' => 3,
        'accepted_per_user_per_day' => 50,
        'accepted_per_application_per_day' => 400,
        'capacity_delay_seconds' => 5,
        'authenticated_requests_per_minute' => env('PIXELFORGE_AUTHENTICATED_REQUESTS_PER_MINUTE', 50),
    ],
];
