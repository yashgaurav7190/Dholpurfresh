<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Whose data a /api/sub-admin request is about. A Sub Admin always works on
 * their own; an Admin / Super Admin names the Sub Admin in the X-Sub-Admin-Id
 * header (lists may leave it out to see every Sub Admin). The signed-in user
 * stays the actor, so history shows who really did it.
 */
class ResolveSubAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $subAdmin = null;

        if ($user->role === Role::SubAdmin) {
            $subAdmin = $user;
        } elseif ($user->role->isAdminLike() && $request->headers->has('X-Sub-Admin-Id')) {
            $subAdmin = User::ofRole(Role::SubAdmin)->where('deleted', false)->find((int) $request->header('X-Sub-Admin-Id'));
            if ($subAdmin === null) {
                return response()->json(['message' => 'Sub Admin not found.'], 404);
            }
        }
        $request->attributes->set('subAdmin', $subAdmin);

        return $next($request);
    }
}
