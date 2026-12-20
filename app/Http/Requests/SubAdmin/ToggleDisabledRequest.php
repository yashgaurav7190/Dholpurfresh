<?php

namespace App\Http\Requests\SubAdmin;

use App\Http\Requests\ApiRequest;

class ToggleDisabledRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'disabled' => ['required', 'boolean:strict'],
        ];
    }

    public function messages(): array
    {
        return [
            'disabled.*' => "Field 'disabled' is required and must be a boolean.",
        ];
    }
}
