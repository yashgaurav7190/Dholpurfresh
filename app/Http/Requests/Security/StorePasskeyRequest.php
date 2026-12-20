<?php

namespace App\Http\Requests\Security;

use App\Http\Requests\ApiRequest;

class StorePasskeyRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'challengeId' => ['required', 'string', 'max:100'],
            'credential' => ['required', 'array'],
            'name' => ['required', 'string', 'max:60'],
        ];
    }

    public function messages(): array
    {
        return ['name.required' => 'Give the passkey a name, e.g. "Office laptop".'];
    }
}
