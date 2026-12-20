<?php

namespace App\Http\Requests\SuperAdmin;

use App\Http\Requests\ApiRequest;

class StoreAdminRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
            'nickName' => ['nullable', 'string'],
            'email' => ['required', 'string', 'email'],
            'phoneNumber' => ['required', 'string', 'regex:/^(\+\d{1,4}\s*)?\d{10}$/'],
            'addressLine' => ['nullable', 'string'],
            'city' => ['nullable', 'string'],
            'state' => ['nullable', 'string'],
            'pincode' => ['nullable', 'string', 'regex:/^\d{6}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.email' => 'Invalid email format.',
            'phoneNumber.regex' => 'Invalid phone number format. Must be 10 digits, optionally preceded by a country code (e.g., +1 1234567890 or 1234567890).',
            '*.required' => 'All fields are required and must be valid strings.',
            'pincode.regex' => 'Invalid pincode format. Must be 6 digits.',
        ];
    }
}
