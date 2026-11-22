<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Automation Whitelist
    |--------------------------------------------------------------------------
    |
    | Only users whose emails are listed here can access the automation
    | features. Stored as comma-separated values in .env.
    |
    */
    'whitelist' => array_values(array_filter(array_map(
        fn (string $email) => strtolower(trim($email)),
        explode(',', (string) env('AUTOMATION_WHITELIST', ''))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Daily Outreach Limit
    |--------------------------------------------------------------------------
    |
    | Maximum number of outreach emails that can be sent per account per day.
    | Defaults to 25.
    |
    */
    'daily_limit' => (int) env('AUTOMATION_DAILY_LIMIT', 25),

    /*
    |--------------------------------------------------------------------------
    | Sending Delay (seconds)
    |--------------------------------------------------------------------------
    |
    | Random delay between outreach emails sent in sequence (60-180 seconds).
    |
    */
    'delay_min' => (int) env('AUTOMATION_DELAY_MIN', 60),
    'delay_max' => (int) env('AUTOMATION_DELAY_MAX', 180),

    /*
    |--------------------------------------------------------------------------
    | Maximum Send Attempts
    |--------------------------------------------------------------------------
    |
    | Maximum retry attempts per outreach message before marking permanently failed.
    |
    */
    'max_attempts' => (int) env('AUTOMATION_MAX_ATTEMPTS', 3),

    /*
    |--------------------------------------------------------------------------
    | Outreach Sending Mode
    |--------------------------------------------------------------------------
    |
    | Supported: "dry_run", "allowlist", "live" (default: "dry_run")
    | - dry_run: Logs the outgoing message, does NOT contact external API.
    | - allowlist: Only sends to emails listed in OUTREACH_ALLOWED_RECIPIENTS.
    | - live: Only active if APP_ENV=production and explicitly set.
    |
    */
    'mode' => env('OUTREACH_MODE', 'dry_run'),

    'allowed_recipients' => array_values(array_filter(array_map(
        fn (string $email) => strtolower(trim($email)),
        explode(',', (string) env('OUTREACH_ALLOWED_RECIPIENTS', ''))
    ))),
];
