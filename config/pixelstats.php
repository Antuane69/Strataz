<?php

return [
    'cache_namespace' => env('PIXELSTATS_CACHE_NAMESPACE', strtolower((string) env('APP_NAME', 'PixelStats')) === 'strataz' ? 'strataz' : 'pixelstats'),
    'queue_connection' => env('PIXELSTATS_QUEUE_CONNECTION', env('STRATAZ_QUEUE_CONNECTION', 'pixelstats')),
    'ca_bundle' => env('PIXELSTATS_CA_BUNDLE', env('STRATAZ_CA_BUNDLE')),
    'sports' => [
        'key' => env('API_SPORTS_KEY'),
        'url' => 'https://v1.american-football.api-sports.io',
        'daily_limit' => (int) env('API_SPORTS_DAILY_LIMIT', 100),
        'league' => 1,
        'date_window' => min(7, max(1, (int) env('API_SPORTS_DATE_WINDOW', 1))),
    ],
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'url' => 'https://generativelanguage.googleapis.com/v1beta',
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'daily_limit' => (int) env('GEMINI_DAILY_LIMIT', 30),
    ],
    'football' => [
        'key' => env('API_FOOTBALL_KEY', env('API_SPORTS_KEY')),
        'url' => 'https://v3.football.api-sports.io',
        'daily_limit' => (int) env('API_FOOTBALL_DAILY_LIMIT', 100),
        'league' => 39,
    ],
    'tavily' => [
        'key' => env('TAVILY_API_KEY'),
        'url' => 'https://api.tavily.com',
        'monthly_limit' => (int) env('TAVILY_MONTHLY_LIMIT', 1000),
    ],
    'calendar_minutes' => (int) env('PIXELSTATS_CALENDAR_MINUTES', env('STRATAZ_CALENDAR_MINUTES', 360)),
    'detail_minutes' => (int) env('PIXELSTATS_DETAIL_MINUTES', env('STRATAZ_DETAIL_MINUTES', 360)),
    'near_game_minutes' => (int) env('PIXELSTATS_NEAR_GAME_MINUTES', env('STRATAZ_NEAR_GAME_MINUTES', 90)),
    'live_minutes' => (int) env('PIXELSTATS_LIVE_MINUTES', env('STRATAZ_LIVE_MINUTES', 30)),
    'detail_view_minutes' => (int) env('PIXELSTATS_DETAIL_VIEW_MINUTES', env('STRATAZ_DETAIL_VIEW_MINUTES', 5)),
    'public_refresh_minutes' => max(5, (int) env('PIXELSTATS_PUBLIC_REFRESH_MINUTES', env('STRATAZ_PUBLIC_REFRESH_MINUTES', 30))),
    'closing_quota_percent' => 20,
    'calendar_quota_percent' => 10,
];
