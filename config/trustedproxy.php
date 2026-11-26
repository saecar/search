<?php

$proxies = trim((string) env('TRUSTED_PROXIES', ''));

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Set TRUSTED_PROXIES in .env to a comma-separated list of reverse proxy
    | IP/CIDR addresses (or '*' when behind managed cloud load balancers).
    | Leave empty so spoofed X-Forwarded-* / Forwarded headers are ignored.
    |
    */
    'proxies' => match (true) {
        $proxies === '' => null,
        $proxies === '*', $proxies === '**' => '*',
        default => array_values(array_filter(array_map('trim', explode(',', $proxies)))),
    },

];
