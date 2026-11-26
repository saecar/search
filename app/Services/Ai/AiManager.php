<?php

namespace App\Services\Ai;

use App\Exceptions\AiPermanentException;
use App\Services\Ai\Contracts\AiProvider;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class AiManager
{
    /**
     * @var array<string, AiProvider>
     */
    protected array $providers = [];

    public function __construct(
        protected ?AiCircuitBreakerService $circuitBreaker = null
    ) {
        $this->circuitBreaker ??= app(AiCircuitBreakerService::class);
    }

    /**
     * Build or retrieve an AI provider instance by name and optional model.
     */
    public function provider(?string $name = null, ?string $model = null): AiProvider
    {
        $name = $name ?: (string) config('ai.default', 'gemini');
        $cacheKey = $model ? "{$name}:{$model}" : $name;

        if (! isset($this->providers[$cacheKey])) {
            $this->providers[$cacheKey] = $this->createProvider($name, $model);
        }

        return $this->providers[$cacheKey];
    }

    /**
     * Resolve provider for a specific task (cv, match, draft).
     */
    public function forTask(string $task): AiProvider
    {
        $override = config("ai.tasks.{$task}");

        return $this->provider($override);
    }

    /**
     * Execute an AI operation with automatic retry once and fallback to lighter Gemini model if configured.
     * Permanent errors (400, 401, 403, 404) are NOT retried and NOT failed over.
     *
     * @template T
     *
     * @param  callable(AiProvider): T  $operation
     * @return T
     */
    public function execute(string $task, callable $operation): mixed
    {
        $this->circuitBreaker->ensureCanExecute();

        $primary = $this->forTask($task);
        $fallbackModel = (string) config('ai.gemini.fallback_model', 'gemini-3.1-flash-lite');

        try {
            // Attempt 1: Primary provider & model
            return $operation($primary);
        } catch (AiPermanentException $pe) {
            // Permanent errors are NOT retried and NOT failed over
            Log::error("Permanent AI Error on task [{$task}]: {$pe->getMessage()}");

            throw $pe;
        } catch (Throwable $e1) {
            $this->circuitBreaker->recordFailure();
            Log::warning("AI Primary Provider ({$primary->getName()} / {$primary->getModel()}) transient error on task [{$task}]: {$e1->getMessage()}. Retrying once...");

            try {
                // Attempt 2: Primary provider retry
                return $operation($primary);
            } catch (AiPermanentException $pe2) {
                throw $pe2;
            } catch (Throwable $e2) {
                Log::warning("AI Primary Provider retry failed on task [{$task}]: {$e2->getMessage()}");

                if (! empty($fallbackModel) && $fallbackModel !== $primary->getModel()) {
                    Log::info("Failing over to AI Fallback Model [{$fallbackModel}] on Gemini for task [{$task}]");
                    $fallback = $this->provider('gemini', $fallbackModel);

                    return $operation($fallback);
                }

                throw $e2;
            }
        }
    }

    protected function createProvider(string $name, ?string $model = null): AiProvider
    {
        return match ($name) {
            'gemini' => new GeminiProvider(
                apiKey: (string) config('ai.gemini.api_key', ''),
                model: $model ?: (string) config('ai.gemini.model', 'gemini-3.5-flash-lite'),
                baseUrl: (string) config('ai.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'),
                timeout: (int) config('ai.gemini.timeout', 30)
            ),
            'claude' => class_exists(ClaudeProvider::class) ? new ClaudeProvider(
                apiKey: (string) config('ai.claude.api_key', ''),
                model: $model ?: (string) config('ai.claude.model', 'claude-3-7-sonnet-20250219'),
                version: (string) config('ai.claude.version', '2023-06-01'),
                baseUrl: (string) config('ai.claude.base_url', 'https://api.anthropic.com/v1'),
                timeout: (int) config('ai.claude.timeout', 30)
            ) : throw new InvalidArgumentException('Claude provider tidak aktif.'),
            default => throw new InvalidArgumentException("AI Provider [{$name}] tidak didukung."),
        };
    }
}
