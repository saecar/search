<?php

namespace App\Http\Controllers\Api\V1\Automation;

use App\Http\Controllers\Controller;
use App\Models\GoogleToken;
use App\Models\User;
use App\Services\GmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GoogleAuthController extends Controller
{
    /**
     * Get Google OAuth redirect authorization URL.
     */
    public function redirect(Request $request, GmailService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Pass user ID as state parameter for correlation if needed
        $state = base64_encode(json_encode([
            'user_id' => $user->id,
            'time' => time(),
        ]));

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

        if ($error || empty($code)) {
            return response()->json([
                'message' => "Google OAuth dibatalkan atau terjadi kesalahan: {$error}",
            ], 400);
        }

        // Identify user either from authenticated session or state parameter
        $user = $request->user();
        if (! $user && $state = $request->input('state')) {
            $decoded = json_decode(base64_decode($state), true);
            if (! empty($decoded['user_id'])) {
                $user = User::find($decoded['user_id']);
            }
        }

        if (! $user) {
            return response()->json(['message' => 'User tidak dapat diidentifikasi.'], 401);
        }

        $tokenData = $service->handleCallback($code);

        GoogleToken::updateOrCreate([
            'user_id' => $user->id,
        ], [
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
            'email' => $tokenData['email'] ?? null,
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
            'expires_at' => $token?->expires_at?->toISOString(),
            'is_expired' => $token ? $token->isExpired() : null,
        ]);
    }

    /**
     * Disconnect Google account.
     */
    public function disconnect(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->googleToken()->delete();

        return response()->json([
            'message' => 'Akun Google berhasil diputuskan.',
        ]);
    }
}
