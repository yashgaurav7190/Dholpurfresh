<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\SubAdmin\OnboardVendorRequest;

/** Vendor onboarding by an Admin: the same fields plus the owning Sub Admin. */
class AdminOnboardVendorRequest extends OnboardVendorRequest
{
    public function rules(): array
    {
        return parent::rules() + ['subAdminId' => ['required', 'integer']];
    }

    public function messages(): array
    {
        return ['subAdminId.required' => 'Please choose the Sub Admin this vendor belongs to.'] + parent::messages();
    }
}
