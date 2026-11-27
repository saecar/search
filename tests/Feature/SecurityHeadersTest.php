<?php

use Illuminate\Support\Facades\Config;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

afterEach(function () {
    SymfonyRequest::setTrustedHosts([]);
    SymfonyRequest::setTrustedProxies([], SymfonyRequest::HEADER_X_FORWARDED_FOR | SymfonyRequest::HEADER_X_FORWARDED_HOST | SymfonyRequest::HEADER_X_FORWARDED_PORT | SymfonyRequest::HEADER_X_FORWARDED_PROTO);
    app()->detectEnvironment(fn () => 'testing');
});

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

test('untrusted host header is rejected in production', function () {
    app()->detectEnvironment(fn () => 'production');
    Config::set('app.trusted_hosts', ['^api\.webpkl\.test$']);

    $this->getJson('http://evil.attacker.com/up')
        ->assertStatus(400);

    SymfonyRequest::setTrustedHosts([]);

    $this->getJson('http://api.webpkl.test/up')
        ->assertStatus(200);
});

test('spoofed forwarded headers are ignored when client ip is not a trusted proxy', function () {
    app()->detectEnvironment(fn () => 'production');
    Config::set('app.trusted_hosts', ['^api\.webpkl\.test$']);
    Config::set('trustedproxy.proxies', ['10.0.0.10']);

    $response = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.25'])
        ->withHeaders([
            'X-Forwarded-Host' => 'phishing.attacker.com',
            'X-Forwarded-Proto' => 'https',
            'Forwarded' => 'for=203.0.113.9;host=phishing.attacker.com;proto=https',
        ])
        ->getJson('http://api.webpkl.test/up');

    $response->assertStatus(200);
    expect(request()->getHost())->toBe('api.webpkl.test')
        ->and(request()->ip())->toBe('198.51.100.25');
});

test('forwarded headers from configured trusted proxy are respected when host is trusted', function () {
    app()->detectEnvironment(fn () => 'production');
    Config::set('app.trusted_hosts', ['^api\.webpkl\.test$']);
    Config::set('trustedproxy.proxies', ['10.0.0.10']);

    $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.10'])
        ->withHeaders([
            'X-Forwarded-Host' => 'api.webpkl.test',
            'X-Forwarded-For' => '203.0.113.44',
            'X-Forwarded-Proto' => 'https',
        ])
        ->getJson('http://internal-lb.local/up');

    $response->assertStatus(200);
    expect(request()->getHost())->toBe('api.webpkl.test')
        ->and(request()->ip())->toBe('203.0.113.44');
});

test('cors allows configured vite origin and never echoes untrusted origin', function () {
    Config::set('cors.allowed_origins', ['http://localhost:5173']);

    $allowedResponse = $this->withHeaders([
        'Origin' => 'http://localhost:5173',
        'Access-Control-Request-Method' => 'GET',
    ])->options('/api/v1/companies');

    $allowedResponse->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');

    $blockedResponse = $this->withHeaders([
        'Origin' => 'https://untrusted.example.com',
        'Access-Control-Request-Method' => 'GET',
    ])->options('/api/v1/companies');

    expect($blockedResponse->headers->get('Access-Control-Allow-Origin'))
        ->not->toBe('https://untrusted.example.com')
        ->not->toBe('*');

    Config::set('cors.allowed_origins', ['http://localhost:5173', 'https://vite.example.com']);

    $customAllowedResponse = $this->withHeaders([
        'Origin' => 'https://vite.example.com',
        'Access-Control-Request-Method' => 'GET',
    ])->options('/api/v1/companies');

    $customAllowedResponse->assertHeader('Access-Control-Allow-Origin', 'https://vite.example.com');

    $multiBlockedResponse = $this->withHeaders([
        'Origin' => 'https://untrusted.example.com',
        'Access-Control-Request-Method' => 'GET',
    ])->options('/api/v1/companies');

    expect($multiBlockedResponse->headers->get('Access-Control-Allow-Origin'))->toBeNull();
});

test('app_url localhost:8000 allows localhost:8000 when trusted_hosts is empty and blocks other hosts', function () {
    app()->detectEnvironment(fn () => 'production');
    Config::set('app.url', 'http://localhost:8000');
    Config::set('app.trusted_hosts', []);

    $this->getJson('http://localhost:8000/up')->assertStatus(200);
    $this->getJson('http://127.0.0.1:8000/up')->assertStatus(400);
    $this->getJson('http://sub.localhost:8000/up')->assertStatus(400);
    $this->getJson('http://evil.attacker.com:8000/up')->assertStatus(400);
});

test('explicit trusted_hosts adds 127.0.0.1 alongside localhost:8000 without weakening host checks', function () {
    app()->detectEnvironment(fn () => 'production');

    $prevEnv = $_ENV['TRUSTED_HOSTS'] ?? null;
    $prevServer = $_SERVER['TRUSTED_HOSTS'] ?? null;
    $prevGetenv = getenv('TRUSTED_HOSTS');

    try {
        $_ENV['TRUSTED_HOSTS'] = 'localhost:8000,127.0.0.1';
        $_SERVER['TRUSTED_HOSTS'] = 'localhost:8000,127.0.0.1';
        putenv('TRUSTED_HOSTS=localhost:8000,127.0.0.1');

        $appConfig = require config_path('app.php');
        Config::set('app.trusted_hosts', $appConfig['trusted_hosts']);
    } finally {
        if ($prevEnv === null) {
            unset($_ENV['TRUSTED_HOSTS']);
        } else {
            $_ENV['TRUSTED_HOSTS'] = $prevEnv;
        }
        if ($prevServer === null) {
            unset($_SERVER['TRUSTED_HOSTS']);
        } else {
            $_SERVER['TRUSTED_HOSTS'] = $prevServer;
        }
        if ($prevGetenv === false) {
            putenv('TRUSTED_HOSTS');
        } else {
            putenv("TRUSTED_HOSTS={$prevGetenv}");
        }
    }

    expect(config('app.trusted_hosts'))->toBe(['^localhost$', '^127\.0\.0\.1$']);

    $this->getJson('http://localhost:8000/up')->assertStatus(200);
    SymfonyRequest::setTrustedHosts([]);
    $this->getJson('http://127.0.0.1:8000/up')->assertStatus(200);
    SymfonyRequest::setTrustedHosts([]);
    $this->getJson('http://sub.localhost:8000/up')->assertStatus(400);
    SymfonyRequest::setTrustedHosts([]);
    $this->getJson('http://evil.attacker.com/up')->assertStatus(400);
});
