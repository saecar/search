<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cv\ScanCvRequest;
use App\Jobs\ScanCvJob;
use App\Models\OutreachMessage;
use App\Models\Profile;
use App\Models\User;
use App\Services\Ai\AiCircuitBreakerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CvController extends Controller
{
    /**
     * Upload CV (PDF) and dispatch AI extraction job.
     */
    public function scan(ScanCvRequest $request, AiCircuitBreakerService $circuitBreaker): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // 1. Quota check per user for CV scan
        $circuitBreaker->ensureUserCanScanCv($user->id);

        $file = $request->file('cv');
        $path = (string) $file?->store('cv', 'local');

        /** @var Profile $profile */
        $profile = $user->profile()->firstOrCreate([], [
            'cv_scan_status' => 'pending',
        ]);

        $profile->update([
            'cv_path' => $path,
            'cv_scan_status' => 'pending',
        ]);

        ScanCvJob::dispatch($profile->id, $path);

        return response()->json([
            'message' => 'CV berhasil diunggah dan sedang diproses oleh AI.',
            'status' => 'pending',
            'cv_path' => $path,
            'profile_id' => $profile->id,
        ], 202);
    }

    /**
     * Check CV scan status and extracted results.
     */
    public function status(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $profile = $user->profile;

        if (! $profile) {
            return response()->json([
                'status' => 'idle',
                'result' => null,
                'cv_path' => null,
            ]);
        }

        return response()->json([
            'status' => $profile->cv_scan_status,
            'result' => $profile->cv_scan_result,
            'cv_path' => $profile->cv_path,
            'jurusan' => $profile->jurusan,
            'skills' => $profile->skills ?? [],
            'ringkasan' => $profile->ringkasan,
            'ai_provider' => $profile->ai_provider,
            'ai_model' => $profile->ai_model,
        ]);
    }

    /**
     * Delete the uploaded CV file and clear extracted profile scan results.
     */
    public function destroy(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $hasActiveOutreach = OutreachMessage::where('user_id', $user->id)
            ->whereIn('status', [OutreachMessage::STATUS_QUEUED, OutreachMessage::STATUS_SENDING])
            ->exists();

        if ($hasActiveOutreach) {
            return response()->json([
                'message' => 'CV tidak dapat dihapus karena masih terdapat pesan outreach berstatus queued atau sending yang menggunakan CV ini.',
            ], 409);
        }

        $profile = $user->profile;

        if ($profile) {
            if ($profile->cv_path && Storage::disk('local')->exists($profile->cv_path)) {
                Storage::disk('local')->delete($profile->cv_path);
            }

            $profile->update([
                'cv_path' => null,
                'cv_scan_status' => 'idle',
                'cv_scan_result' => null,
                'jurusan' => null,
                'skills' => [],
                'ringkasan' => null,
                'ai_provider' => null,
                'ai_model' => null,
            ]);
        }

        return response()->json([
            'message' => 'File CV dan riwayat hasil scan berhasil dihapus.',
        ]);
    }
}
