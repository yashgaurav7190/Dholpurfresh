<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\SubAdmin\OnboardSupervisorRequest;

/** Supervisor onboarding by an Admin: the same fields plus the owning Sub Admin. */
class AdminOnboardSupervisorRequest extends OnboardSupervisorRequest
{
    public function rules(): array
    {
        return parent::rules() + ['subAdminId' => ['required', 'integer']];
    }

    public function messages(): array
    {
        return ['subAdminId.required' => 'Please choose the Sub Admin this supervisor belongs to.'] + parent::messages();
    }
}
