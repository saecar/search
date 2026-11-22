<?php

namespace App\Http\Controllers\Api\V1\Automation;

use App\Http\Controllers\Controller;
use App\Models\GoogleToken;
use App\Models\User;
use App\Services\GmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class GoogleAuthController extends Controller
{
    /**
     * Get Google OAuth redirect authorization URL.
     */
    public function redirect(Request $request, GmailService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $nonce = bin2hex(random_bytes(16));
        $time = time();
        $signature = hash_hmac('sha256', "{$user->id}|{$nonce}|{$time}", (string) config('app.key'));

        // Store nonce in cache with 10-minute TTL
        Cache::put("oauth_state:{$nonce}", $user->id, now()->addMinutes(10));

        $payload = json_encode([
            'user_id' => $user->id,
            'nonce' => $nonce,
            'time' => $time,
            'sig' => $signature,
        ]);

        if ($payload === false) {
            return response()->json([
                'message' => 'Gagal membuat signed state untuk Google OAuth.',
            ], 500);
        }

        $state = base64_encode($payload);

        $url = $service->getAuthUrl($state);

        return response()->json([
            'url' => $url,
        ]);
    }

    /**
     * Handle OAuth callback from Google.
     */
    public function callback(Request $request, GmailService $service): JsonResponse|RedirectResponse
    {
        $code = (string) $request->input('code');
        $error = $request->input('error');
        $rawState = (string) $request->input('state');

        if ($error || empty($code)) {
            return response()->json([
                'message' => "Google OAuth dibatalkan atau terjadi kesalahan: {$error}",
            ], 400);
        }

        if (empty($rawState)) {
            return response()->json([
                'message' => 'State parameter tidak ditemukan.',
            ], 400);
        }

        $decodedState = json_decode(base64_decode($rawState), true);
        if (
            ! is_array($decodedState)
            || empty($decodedState['user_id'])
            || empty($decodedState['nonce'])
            || empty($decodedState['time'])
            || empty($decodedState['sig'])
        ) {
            return response()->json([
                'message' => 'State parameter tidak valid atau format salah.',
            ], 400);
        }

        $stateUserId = (int) $decodedState['user_id'];
        $nonce = (string) $decodedState['nonce'];
        $timestamp = (int) $decodedState['time'];
        $receivedSig = (string) $decodedState['sig'];

        // Verify HMAC signature
        $expectedSig = hash_hmac('sha256', "{$stateUserId}|{$nonce}|{$timestamp}", (string) config('app.key'));
        if (! hash_equals($expectedSig, $receivedSig)) {
            return response()->json([
                'message' => 'Tanda tangan state OAuth tidak valid (tampered).',
            ], 400);
        }

        // Check 10-minute expiry
        if (abs(time() - $timestamp) > 600) {
            return response()->json([
                'message' => 'State OAuth telah kedaluwarsa (>10 menit).',
            ], 400);
        }

        // Prevent replay attacks by consuming single-use nonce
        $cachedUserId = Cache::pull("oauth_state:{$nonce}");
        if (! $cachedUserId || (int) $cachedUserId !== $stateUserId) {
            return response()->json([
                'message' => 'State OAuth sudah pernah digunakan atau tidak ditemukan (replay attack dicegah).',
            ], 400);
        }

        // Identify user
        $user = $request->user();
        if (! $user) {
            $user = User::find($stateUserId);
        }

        if (! $user) {
            return response()->json(['message' => 'User tidak dapat diidentifikasi.'], 401);
        }

        $tokenData = $service->handleCallback($code);
        $googleEmail = strtolower(trim((string) ($tokenData['email'] ?? '')));

        if (! empty($googleEmail)) {
            $existingOtherUser = GoogleToken::where('google_email', $googleEmail)
                ->where('user_id', '!=', $user->id)
                ->exists();

            if ($existingOtherUser) {
                return response()->json([
                    'message' => 'Akun Google ini sudah terhubung dengan pengguna lain. 1 akun Google hanya dapat digunakan oleh 1 user.',
                ], 422);
            }
        }

        GoogleToken::updateOrCreate([
            'user_id' => $user->id,
        ], [
            'google_email' => $googleEmail ?: null,
            'access_token' => $tokenData['access_token'],
            'refresh_token' => $tokenData['refresh_token'] ?: null,
            'expires_at' => $tokenData['expires_at'],
        ]);

        $frontendUrl = config('services.google.frontend_redirect_url');
        if ($frontendUrl && $request->wantsJson() === false) {
            return redirect()->away($frontendUrl);
        }

        return response()->json([
            'message' => 'Akun Google/Gmail berhasil dihubungkan.',
            'email' => $googleEmail ?: ($tokenData['email'] ?? null),
            'expires_at' => $tokenData['expires_at']?->toISOString(),
        ]);
    }

    /**
     * Check if authenticated user has connected Gmail account.
     */
    public function status(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $token = $user->googleToken()->first();

        return response()->json([
            'connected' => $token !== null,
            'google_email' => $token?->google_email,
            'expires_at' => $token?->expires_at?->toISOString(),
            'is_expired' => $token ? $token->isExpired() : null,
        ]);
    }

    /**
     * Disconnect Google account.
     */
    public function disconnect(Request $request, GmailService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $token = $user->googleToken()->first();

        if ($token) {
            $service->revokeToken($token);
            $token->delete();
        }

        return response()->json([
            'message' => 'Akun Google berhasil diputuskan.',
        ]);
    }
}
