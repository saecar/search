<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default AI Provider
    |--------------------------------------------------------------------------
    |
    | Supported: "gemini", "claude"
    |
    */
    'default' => env('AI_PROVIDER', 'gemini'),

    /*
    |--------------------------------------------------------------------------
    | Fallback AI Provider (Optional)
    |--------------------------------------------------------------------------
    |
    | Used if the primary provider fails with temporary errors or schema validation.
    |
    */
    'fallback' => env('AI_FALLBACK_PROVIDER', null),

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

    /*
    |--------------------------------------------------------------------------
    | Gemini API Configuration
    |--------------------------------------------------------------------------
    */
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY', ''),
        'model' => env('GEMINI_MODEL', 'gemini-1.5-flash'),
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
        'model' => env('ANTHROPIC_MODEL', 'claude-3-5-sonnet-20241022'),
        'version' => env('ANTHROPIC_VERSION', '2023-06-01'),
        'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com/v1'),
        'timeout' => (int) env('ANTHROPIC_TIMEOUT', 30),
    ],
];
