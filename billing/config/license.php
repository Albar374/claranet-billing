<?php

return [
    'github_repo' => env('UPDATE_GITHUB_REPO', 'rglprnm/billing-isp'),
    'github_branch' => env('UPDATE_GITHUB_BRANCH', 'main'),
    'github_token' => env('UPDATE_GITHUB_TOKEN'),

    // Cache live validation result to avoid hitting GitHub on every request.
    'cache_minutes' => (int) env('LICENSE_CACHE_MINUTES', 15),

    // Keep the last successful validation longer so temporary network issues
    // do not immediately lock the application.
    'stale_days' => (int) env('LICENSE_STALE_DAYS', 7),
];
