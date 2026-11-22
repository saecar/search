<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default AI Provider
    |--------------------------------------------------------------------------
    |
    | Only "gemini" is active for this project.
    |
    */
    'default' => env('AI_PROVIDER', 'gemini'),

    /*
    |--------------------------------------------------------------------------
    | Gemini API Configuration
    |--------------------------------------------------------------------------
    */
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY', ''),
        'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
        'fallback_model' => env('GEMINI_FALLBACK_MODEL', 'gemini-3.5-flash-lite'),
        'rpm' => (int) env('GEMINI_RPM', 15),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Per-Task AI Provider Overrides
    |--------------------------------------------------------------------------
    */
    'tasks' => [
        'cv' => env('AI_PROVIDER_CV', null),
        'match' => env('AI_PROVIDER_MATCH', null),
        'draft' => env('AI_PROVIDER_DRAFT', null),
    ],
];
