<?php

namespace App\Services\Ai;

use App\Models\AiUsageLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AiCircuitBreakerService
{
    /**
     * Check if AI operations are allowed (circuit breaker and global daily limit).
     */
    public function ensureCanExecute(): void
    {
        // 1. Check temporary circuit breaker (consecutive failures)
        if (Cache::has('ai_circuit_breaker_tripped')) {
            throw new RuntimeException('Circuit breaker aktif: terjadi lonjakan kegagalan API AI beruntun. Panggilan ditangguhkan sementara.');
        }

        // 2. Check global daily limit
        $timezone = (string) config('app.timezone', 'UTC');
        $todayStart = Carbon::now($timezone)->startOfDay();
        $globalDailyLimit = (int) config('ai.global_daily_limit', 1000);

        $globalCallsToday = AiUsageLog::where('created_at', '>=', $todayStart)->count();

        if ($globalCallsToday >= $globalDailyLimit) {
            Log::alert("AI Global Circuit Breaker TRIPPED! Daily limit reached: {$globalCallsToday}/{$globalDailyLimit}");

            throw new RuntimeException("Circuit breaker aktif: batas kuota harian panggilan AI global ({$globalDailyLimit}) telah tercapai.");
        }
    }

    /**
     * Check per-user daily quota for CV scanning.
     */
    public function ensureUserCanScanCv(int $userId): void
    {
        $timezone = (string) config('app.timezone', 'UTC');
        $todayStart = Carbon::now($timezone)->startOfDay();
        $limit = (int) config('ai.cv_daily_limit_per_user', 5);

        $scansToday = AiUsageLog::where('user_id', $userId)
            ->where('task', 'cv')
            ->where('created_at', '>=', $todayStart)
            ->count();

        if ($scansToday >= $limit) {
            throw ValidationException::withMessages([
                'cv' => ["Anda telah mencapai batas maksimal kuota scan CV ({$limit} kali per hari)."],
            ]);
        }
    }

    /**
     * Record token usage in database and reset failure counter on success.
     */
    public function recordSuccess(?int $userId, string $task, string $provider, string $model, int $promptTokens = 0, int $candidateTokens = 0, int $totalTokens = 0): void
    {
        Cache::forget('ai_consecutive_failures');

        AiUsageLog::create([
            'user_id' => $userId,
            'task' => $task,
            'ai_provider' => $provider,
            'ai_model' => $model,
            'prompt_tokens' => $promptTokens,
            'candidate_tokens' => $candidateTokens,
            'total_tokens' => $totalTokens,
            'created_at' => now(),
        ]);
    }

    /**
     * Record failure and trip circuit breaker if consecutive failures exceed threshold.
     */
    public function recordFailure(): void
    {
        $threshold = (int) config('ai.circuit_breaker_threshold', 5);
        $failures = (int) Cache::increment('ai_consecutive_failures');

        if ($failures >= $threshold) {
            Cache::put('ai_circuit_breaker_tripped', true, 60); // Trip for 60 seconds
            Log::alert("AI Circuit Breaker tripped for 60s after {$failures} consecutive failures.");
        }
    }
}
