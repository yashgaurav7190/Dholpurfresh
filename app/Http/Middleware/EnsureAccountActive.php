<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects tokens of disabled or soft-deleted accounts (same messages as the
 * Node jwtAuth middleware).
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ($user->disabled || $user->deleted)) {
            return response()->json([
                'message' => $user->deleted
                    ? 'Your account has been deleted. Please contact support.'
                    : 'Your account is disabled. Please contact support.',
            ], 403);
        }

        return $next($request);
    }
}
