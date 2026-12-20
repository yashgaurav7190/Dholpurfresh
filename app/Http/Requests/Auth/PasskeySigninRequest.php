<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\ApiRequest;
use App\Rules\WebPanelRole;

class PasskeySigninRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'challengeId' => ['required', 'string', 'max:100'],
            'credential' => ['required', 'array'],
            'role' => ['required', 'string', new WebPanelRole],
        ];
    }
}
