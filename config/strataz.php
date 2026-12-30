<?php

return [
    'queue_connection' => env('STRATAZ_QUEUE_CONNECTION', 'strataz'),
    'ca_bundle' => env('STRATAZ_CA_BUNDLE'),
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
    'calendar_minutes' => (int) env('STRATAZ_CALENDAR_MINUTES', 360),
    'detail_minutes' => (int) env('STRATAZ_DETAIL_MINUTES', 360),
    'near_game_minutes' => (int) env('STRATAZ_NEAR_GAME_MINUTES', 90),
    'live_minutes' => (int) env('STRATAZ_LIVE_MINUTES', 30),
    'detail_view_minutes' => (int) env('STRATAZ_DETAIL_VIEW_MINUTES', 5),
];
