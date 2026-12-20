<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\ApiRequest;

class ZoneRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        if (is_scalar($this->input('name'))) {
            $this->merge(['name' => trim((string) $this->input('name'))]);
        }
    }

    public function rules(): array
    {
        // , ; | separate several zones in one import cell.
        return ['name' => ['required', 'string', 'max:100', 'not_regex:/[,;|\r\n]/']];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Zone name is required.',
            'name.not_regex' => 'A zone name cannot contain a comma, semicolon or | character.',
        ];
    }
}
