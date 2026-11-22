<?php

use App\Http\Middleware\CheckAutomationWhitelist;
use App\Models\User;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Config::set('automation.whitelist', ['whitelisted@example.com']);
});

test('all registered automation routes except google callback strictly enforce auth:sanctum and whitelist middleware', function () {
    $allRoutes = Route::getRoutes()->getRoutes();

    $automationRoutes = array_filter($allRoutes, function (LaravelRoute $route) {
        return str_starts_with($route->uri(), 'api/v1/automation')
            || str_contains($route->uri(), 'automation/');
    });

    expect($automationRoutes)->not->toBeEmpty();

    $callbackCount = 0;
    $protectedCount = 0;

    foreach ($automationRoutes as $route) {
        $uri = $route->uri();
        $methods = implode('|', $route->methods());
        $middleware = $route->gatherMiddleware();

        if (str_contains($uri, 'automation/google/callback')) {
            $callbackCount++;

            // Single public redirect callback exception
            continue;
        }

        // Must include auth:sanctum
        $hasAuth = in_array('auth:sanctum', $middleware, true);

        // Must include whitelist middleware
        $hasWhitelist = in_array('whitelist', $middleware, true)
            || in_array(CheckAutomationWhitelist::class, $middleware, true);

        expect($hasAuth)
            ->toBeTrue("Route [{$methods} {$uri}] is missing auth:sanctum middleware!");

        expect($hasWhitelist)
            ->toBeTrue("Route [{$methods} {$uri}] is missing whitelist middleware!");

        $protectedCount++;
    }

    expect($callbackCount)->toBe(1)
        ->and($protectedCount)->toBeGreaterThanOrEqual(14);
});

test('unauthenticated request to automation ping is rejected with 401', function () {
    $response = $this->getJson('/api/v1/automation/ping');
    $response->assertStatus(401);
});

test('authenticated unverified or non-whitelisted user to automation ping is rejected with 403', function () {
    $user = User::factory()->create([
        'email' => 'normaluser@example.com',
        'email_verified_at' => now(),
    ]);

    $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/automation/ping');
    $response->assertStatus(403);
});
