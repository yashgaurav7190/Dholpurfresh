<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\ApiRequest;

class OnboardSubAdminRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
            'nickName' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'phoneNumber' => ['required', 'string', 'regex:/^(\+\d{1,4}\s*)?\d{10}$/'],
            'addressLine' => ['required', 'string'],
            'city' => ['required', 'string'],
            'state' => ['required', 'string'],
            'pincode' => ['required', 'string', 'regex:/^\d{6}$/'],
            'zoneIds' => ['required', 'array', 'min:1'],
            'zoneIds.*' => ['integer', 'distinct', 'exists:zones,id,deleted_at,NULL'],
        ];
    }

    public function messages(): array
    {
        return [
            'zoneIds.required' => 'Please choose at least one zone.',
            'zoneIds.min' => 'Please choose at least one zone.',
            'zoneIds.*.exists' => 'A selected zone no longer exists.',
            'email.email' => 'Invalid email format.',
            'phoneNumber.regex' => 'Invalid phone number format. Must be 10 digits, optionally preceded by a country code (e.g., +1 1234567890 or 1234567890).',
            '*.required' => 'All fields are required and must be valid strings.',
            'pincode.regex' => 'Invalid pincode format. Must be 6 digits.',
        ];
    }
}
