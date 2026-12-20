<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiRequest;

class VendorSupervisorVerifyRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'otp' => ['required', 'string', 'regex:/^\d{6}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            '*.required' => 'Email, OTP, are required',
            'otp.regex' => 'Invalid credentials or OTP',
        ];
    }
}
