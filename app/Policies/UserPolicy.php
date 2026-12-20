<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Record-level rules for managing other accounts. Permissions decide which
 * screens a role may use; these decide which accounts it may touch.
 * Denials answer 404 like the Node app, which scoped every lookup by owner.
 */
class UserPolicy
{
    /** Admins manage every vendor; a SubAdmin only the vendors they onboarded. */
    public function manageVendor(User $actor, User $target): Response
    {
        return $target->role === Role::Vendor && ! $target->deleted && $this->ownsOrAdmin($actor, $target)
            ? Response::allow()
            : Response::denyAsNotFound('Vendor not found.');
    }

    /** Admins manage every supervisor; a SubAdmin only those they onboarded. */
    public function manageSupervisor(User $actor, User $target): Response
    {
        return $target->role === Role::Supervisor && ! $target->deleted && $this->ownsOrAdmin($actor, $target)
            ? Response::allow()
            : Response::denyAsNotFound('Supervisor not found.');
    }

    public function manageSubAdmin(User $actor, User $target): Response
    {
        return $actor->role->isAdminLike() && $target->role === Role::SubAdmin && ! $target->deleted
            ? Response::allow()
            : Response::denyAsNotFound('Sub-admin not found.');
    }

    /** Only a Super Admin manages Admin accounts, and never their own. */
    public function manageAdmin(User $actor, User $target): Response
    {
        if ($actor->role !== Role::SuperAdmin || $target->role !== Role::Admin || $target->deleted) {
            return Response::denyAsNotFound('Admin not found.');
        }

        return Response::allow();
    }

    /** Deleted accounts come back only through an Admin; Admin accounts through the Super Admin. */
    public function restore(User $actor, User $target): Response
    {
        $allowed = match ($target->role) {
            Role::SuperAdmin => false,
            Role::Admin => $actor->role === Role::SuperAdmin,
            default => $actor->role->isAdminLike(),
        };

        return $allowed ? Response::allow() : Response::denyAsNotFound('Record not found.');
    }

    private function ownsOrAdmin(User $actor, User $target): bool
    {
        return $actor->role->isAdminLike() || ($actor->role === Role::SubAdmin && $target->onboarded_by === $actor->id);
    }
}
