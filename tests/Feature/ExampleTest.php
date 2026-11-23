<?php

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;

test('health endpoint returns ok', function () {
    $response = $this->get('/up');

    $response->assertOk();
});

test('cache lock warning is emitted when cache driver is file or array outside unit tests', function () {
    Config::set('cache.default', 'file');

    Log::shouldReceive('info')->zeroOrMoreTimes();
    Log::shouldReceive('warning')
        ->once()
        ->withArgs(function ($msg) {
            return str_contains($msg, 'CACHE LOCK WARNING') && str_contains($msg, 'file');
        });

    // Simulate boot in non-test mode
    $provider = new AppServiceProvider(app());
    app()->detectEnvironment(fn () => 'production');

    // Run boot logic via reflection or provider boot
    app()->call([$provider, 'boot']);

    app()->detectEnvironment(fn () => 'testing');
});
