<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\CompanyMatchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class MatchCompaniesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    /**
     * @param  array<int, int>|null  $companyIds
     */
    public function __construct(
        public int $userId,
        public ?array $companyIds = null
    ) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new RateLimited('gemini-api')];
    }

    public function handle(CompanyMatchService $service): void
    {
        $user = User::findOrFail($this->userId);
        $service->match($user, $this->companyIds);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error("MatchCompaniesJob failed for user #{$this->userId}: {$exception?->getMessage()}");
    }
}
