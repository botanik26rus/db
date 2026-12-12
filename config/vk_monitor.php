<?php

return [
    'enabled' => env('VK_MONITOR_ENABLED', false),
    'token_checks_per_minute' => (int) env('VK_TOKEN_CHECKS_PER_MINUTE', 10),
    'token_interval_minutes' => (int) env('VK_TOKEN_INTERVAL_MINUTES', 60),
    'stats_checks_per_minute' => (int) env('VK_STATS_CHECKS_PER_MINUTE', 10),
    'stats_interval_minutes' => (int) env('VK_STATS_INTERVAL_MINUTES', 60),
    'refresh_before_minutes' => (int) env('VK_REFRESH_BEFORE_MINUTES', 10),
    'api_version' => env('VK_API_VERSION', '5.199'),
];
