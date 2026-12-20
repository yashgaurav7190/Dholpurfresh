<?php

namespace App\Http\Middleware;

use App\Models\MaintenanceSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While maintenance mode is on, SubAdmin endpoints answer 423 (the Node app
 * only reported this from the auth check; it is now enforced server side).
 * Admins keep working: they manage the system while it is closed.
 */
class BlockDuringMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->role->isAdminLike() && MaintenanceSetting::enabled()) {
            return response()->json(['message' => 'The application is under maintenance. Please try again later.'], 423);
        }

        return $next($request);
    }
}
