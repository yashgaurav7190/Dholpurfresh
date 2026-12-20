<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiRequest;
use App\Rules\WebPanelRole;

class PasswordSigninRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'max:255'],
            'role' => ['required', 'string', new WebPanelRole],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Email and password are required',
            'password.required' => 'Email and password are required',
        ];
    }
}
