<?php

namespace App\Http\Requests\Security;

use App\Http\Requests\ApiRequest;

class TwoFactorCodeRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'max:32']];
    }

    public function messages(): array
    {
        return ['code.required' => 'Enter the code from your authenticator app.'];
    }
}
