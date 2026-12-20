<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiRequest;

class VendorSupervisorSigninRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Email is required',
        ];
    }
}
