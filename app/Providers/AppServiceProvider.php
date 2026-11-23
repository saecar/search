<?php

namespace App\Providers;

use App\Services\Ai\AiManager;
use App\Services\Ai\Contracts\AiProvider;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AiManager::class, function () {
            return new AiManager;
        });

        $this->app->bind(AiProvider::class, function ($app) {
            return $app->make(AiManager::class)->provider();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Gate::define('viewApiDocs', function ($user = null) {
            return in_array(app()->environment(), ['local', 'testing', 'staging']);
        });

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by($request->input('email').'|'.$request->ip());
        });

        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('import-upload', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('ai-operations', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('gemini-api', function (object $job) {
            $rpm = (int) config('ai.gemini.rpm', 15);

            return Limit::perMinute($rpm);
        });

        Log::info('Outreach sending mode initialized: ['.config('automation.mode', 'dry_run').']');

        // Check cross-process atomic lock driver support
        $cacheStore = (string) config('cache.default');
        if (! app()->runningUnitTests() && in_array($cacheStore, ['file', 'array', 'null'], true)) {
            Log::warning("[CACHE LOCK WARNING] Default CACHE_STORE is set to '{$cacheStore}'. Atomic cross-process locks (e.g. WithoutOverlapping, ShouldBeUnique across workers) require 'database' or 'redis' to prevent race conditions.");
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
