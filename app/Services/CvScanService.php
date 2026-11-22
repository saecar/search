<?php

namespace App\Services;

use App\Models\Profile;
use App\Services\Ai\AiCircuitBreakerService;
use App\Services\Ai\AiManager;
use App\Services\Ai\AiOutputSanitizer;
use App\Services\Ai\Contracts\AiProvider;
use Illuminate\Support\Facades\Log;
use Throwable;

class CvScanService
{
    public function __construct(
        protected AiManager $aiManager,
        protected AiCircuitBreakerService $circuitBreaker
    ) {}

    /**
     * Scan CV and update profile with extracted factual data.
     *
     * @return array{nama: string, jurusan: string, skills: array<string>, ringkasan: string, provider: string, model: string}
     */
    public function scan(Profile $profile, string $pdfFullPath): array
    {
        $profile->update(['cv_scan_status' => 'processing']);

        try {
            /** @var array{nama: string, jurusan: string, skills: array<string>, ringkasan: string, provider: string, model: string} $rawResult */
            $rawResult = $this->aiManager->execute('cv', function (AiProvider $provider) use ($pdfFullPath) {
                return $provider->scanCv($pdfFullPath);
            });

            // Sanitize AI output before storing
            $sanitized = AiOutputSanitizer::sanitizeCvScan($rawResult);
            $result = array_merge($rawResult, $sanitized);

            $profile->update([
                'cv_scan_status' => 'completed',
                'cv_scan_result' => $result,
                'jurusan' => $profile->jurusan ?: ($result['jurusan'] ?? null),
                'skills' => ! empty($profile->skills) ? $profile->skills : ($result['skills'] ?? []),
                'ringkasan' => $profile->ringkasan ?: ($result['ringkasan'] ?? null),
                'ai_provider' => $result['provider'] ?? null,
                'ai_model' => $result['model'] ?? null,
            ]);

            // Update user name if currently blank and extracted name exists
            if (! empty($result['nama']) && empty($profile->user->name)) {
                $profile->user->update(['name' => $result['nama']]);
            }

            // Record token usage per user
            $this->circuitBreaker->recordSuccess(
                userId: $profile->user_id,
                task: 'cv',
                provider: $result['provider'] ?? 'gemini',
                model: $result['model'] ?? (string) config('ai.gemini.model'),
                totalTokens: (int) ($result['tokens'] ?? 150)
            );

            Log::info("CV scan completed for profile #{$profile->id}", [
                'provider' => $result['provider'] ?? null,
                'model' => $result['model'] ?? null,
            ]);

            return $result;
        } catch (Throwable $e) {
            $profile->update(['cv_scan_status' => 'failed']);
            Log::error("CV scan failed for profile #{$profile->id}: {$e->getMessage()}", [
                'exception' => $e,
            ]);

            throw $e;
        }
    }
}
