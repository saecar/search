<?php

namespace App\Http\Middleware;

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
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $whitelist = config('automation.whitelist', []);
        $userEmail = strtolower(trim($user->email));

        if (! in_array($userEmail, $whitelist, true)) {
            return response()->json([
                'message' => 'Akses area automation ditolak. Akun Anda tidak terdaftar dalam whitelist.',
            ], 403);
        }

        return $next($request);
    }
}
