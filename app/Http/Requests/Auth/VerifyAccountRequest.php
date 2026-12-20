<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiRequest;
use App\Rules\WebPanelRole;

class VerifyAccountRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'role' => ['required', 'string', new WebPanelRole],
            'otp' => ['required', 'string', 'regex:/^\d{6}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            '*.required' => 'Email, OTP, and Role are required',
            'otp.regex' => 'Invalid credentials or OTP',
        ];
    }
}
