<?php

namespace App\Jobs;

use App\Models\Profile;
use App\Services\CvScanService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ScanCvJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public int $profileId,
        public string $storagePath
    ) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new RateLimited('gemini-api')];
    }

    public function handle(CvScanService $cvScanService): void
    {
        $profile = Profile::findOrFail($this->profileId);

        $fullPath = Storage::disk('local')->path($this->storagePath);
        if (! file_exists($fullPath) && file_exists($this->storagePath)) {
            $fullPath = $this->storagePath;
        }

        $cvScanService->scan($profile, $fullPath);
    }

    public function failed(?Throwable $exception): void
    {
        $profile = Profile::find($this->profileId);
        $profile?->update(['cv_scan_status' => 'failed']);
    }
}
