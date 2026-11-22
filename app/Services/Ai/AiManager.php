<?php

namespace App\Services\Ai;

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

    /**
     * Build or retrieve an AI provider instance by name.
     */
    public function provider(?string $name = null): AiProvider
    {
        $name = $name ?: config('ai.default', 'gemini');

        if (! isset($this->providers[$name])) {
            $this->providers[$name] = $this->createProvider($name);
        }

        return $this->providers[$name];
    }

    /**
     * Resolve provider for a specific task (cv, match, draft) with fallback.
     */
    public function forTask(string $task): AiProvider
    {
        $override = config("ai.tasks.{$task}");

        return $this->provider($override);
    }

    /**
     * Execute an AI operation with automatic retry once and fallback provider if configured.
     *
     * @template T
     *
     * @param  callable(AiProvider): T  $operation
     * @return T
     */
    public function execute(string $task, callable $operation): mixed
    {
        $primary = $this->forTask($task);
        $fallbackName = config('ai.fallback');

        try {
            // Attempt 1: Primary provider
            return $operation($primary);
        } catch (Throwable $e1) {
            Log::warning("AI Primary Provider ({$primary->getName()}) error on task [{$task}]: {$e1->getMessage()}. Retrying once...");

            try {
                // Attempt 2: Primary provider retry
                return $operation($primary);
            } catch (Throwable $e2) {
                Log::warning("AI Primary Provider retry failed on task [{$task}]: {$e2->getMessage()}");

                if ($fallbackName && $fallbackName !== $primary->getName()) {
                    Log::info("Failing over to AI Fallback Provider [{$fallbackName}] for task [{$task}]");
                    $fallback = $this->provider($fallbackName);

                    return $operation($fallback);
                }

                throw $e2;
            }
        }
    }

    protected function createProvider(string $name): AiProvider
    {
        return match ($name) {
            'gemini' => new GeminiProvider(
                apiKey: (string) config('ai.gemini.api_key', ''),
                model: (string) config('ai.gemini.model', 'gemini-1.5-flash'),
                baseUrl: (string) config('ai.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'),
                timeout: (int) config('ai.gemini.timeout', 30)
            ),
            'claude' => new ClaudeProvider(
                apiKey: (string) config('ai.claude.api_key', ''),
                model: (string) config('ai.claude.model', 'claude-3-5-sonnet-20241022'),
                version: (string) config('ai.claude.version', '2023-06-01'),
                baseUrl: (string) config('ai.claude.base_url', 'https://api.anthropic.com/v1'),
                timeout: (int) config('ai.claude.timeout', 30)
            ),
            default => throw new InvalidArgumentException("AI Provider [{$name}] tidak didukung."),
        };
    }
}
