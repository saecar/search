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
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'fallback_model' => env('GEMINI_FALLBACK_MODEL', 'gemini-2.5-flash-lite'),
        'rpm' => (int) env('GEMINI_RPM', 15),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Anthropic Claude API Configuration
    |--------------------------------------------------------------------------
    */
    'claude' => [
        'api_key' => env('ANTHROPIC_API_KEY', ''),
        'model' => env('ANTHROPIC_MODEL', 'claude-haiku-5-5'),
        'model_match' => env('ANTHROPIC_MODEL_MATCH', 'claude-haiku-5-5'),
        'model_cv' => env('ANTHROPIC_MODEL_CV', 'claude-sonnet-5-5'),
        'version' => env('ANTHROPIC_VERSION', '2023-06-01'),
        'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com/v1'),
        'timeout' => (int) env('ANTHROPIC_TIMEOUT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Usage Limits & Circuit Breaker
    |--------------------------------------------------------------------------
    */
    'cv_daily_limit_per_user' => (int) env('AI_CV_DAILY_LIMIT', 5),
    'cv_retention_days' => (int) env('CV_RETENTION_DAYS', 30),
    'global_daily_limit' => (int) env('AI_GLOBAL_DAILY_LIMIT', 1000),
    'circuit_breaker_threshold' => (int) env('AI_CIRCUIT_BREAKER_FAILURES', 5),
    'max_pdf_size_kb' => (int) env('AI_MAX_PDF_SIZE_KB', 5120),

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
