<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Milk and sales reports may only be edited or deleted by the SubAdmin who
 * uploaded them, or by an Admin. (The Node app let any SubAdmin change any report by id.)
 */
class UploadedReportPolicy
{
    public function modify(User $actor, Model $report): Response
    {
        return $actor->role->isAdminLike() || (int) $report->getAttribute('uploaded_by') === $actor->id
            ? Response::allow()
            : Response::denyAsNotFound('Report not found.');
    }
}
