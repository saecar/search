<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckAutomationWhitelist
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if (! $user->isWhitelisted()) {
            return response()->json([
                'message' => 'Akses area automation ditolak. Akun Anda tidak terdaftar dalam whitelist.',
            ], 403);
        }

        if (! $user->email_verified_at) {
            return response()->json([
                'message' => 'Akses area automation ditolak. Email Anda belum diverifikasi.',
            ], 403);
        }

        return $next($request);
    }
}
