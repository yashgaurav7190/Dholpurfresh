<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\ImportUsersRequest;

/** Vendor / Supervisor import by an Admin; subAdminId is the default owner. */
class ImportTeamRequest extends ImportUsersRequest
{
    public function rules(): array
    {
        return parent::rules() + ['subAdminId' => ['nullable', 'integer']];
    }
}
