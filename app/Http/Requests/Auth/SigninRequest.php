<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiRequest;
use App\Rules\WebPanelRole;

class SigninRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'role' => ['required', 'string', new WebPanelRole],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Email and role are required',
            'role.required' => 'Email and role are required',
        ];
    }
}
