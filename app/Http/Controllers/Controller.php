<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;

abstract class Controller
{
    use AuthorizesRequests;

    /** The Sub Admin whose data is being changed (see ResolveSubAdmin). */
    protected function subAdmin(Request $request): User
    {
        return $this->subAdminOrAll($request) ?? throw new ApiException('Please choose a Sub Admin first.', 400);
    }

    /** Null = an Admin looking at every Sub Admin. */
    protected function subAdminOrAll(Request $request): ?User
    {
        return $request->attributes->get('subAdmin');
    }

    /** Admin lists show deleted records only when asked for (?deleted=1). */
    protected function wantsDeleted(Request $request): bool
    {
        return $request->boolean('deleted') && $request->user()->role->isAdminLike();
    }
}
