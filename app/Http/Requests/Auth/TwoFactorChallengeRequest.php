<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiRequest;

class TwoFactorChallengeRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'challengeToken' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:32'],
        ];
    }

    public function messages(): array
    {
        return ['code.required' => 'Enter the code from your authenticator app or a recovery code.'];
    }
}
