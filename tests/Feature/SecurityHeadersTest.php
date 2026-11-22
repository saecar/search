<?php

test('security headers are present in responses', function () {
    $response = $this->getJson('/up');

    $response->assertHeader('X-Frame-Options', 'DENY');
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
    $response->assertHeader('X-XSS-Protection', '1; mode=block');
    $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

test('hsts header is present in production environment', function () {
    app()->detectEnvironment(fn () => 'production');

    $response = $this->getJson('/up');

    $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
});
