<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rules\Password;

class SetPasswordRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'newPassword' => ['required', 'string', 'max:255', Password::min(8)->letters()->numbers()],
            'passwordOtp' => ['required', 'string', 'regex:/^\d{6}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'newPassword.*' => 'The new password must be at least 8 characters and include letters and numbers.',
            'passwordOtp.*' => 'A valid 6-digit OTP is required.',
        ];
    }
}
