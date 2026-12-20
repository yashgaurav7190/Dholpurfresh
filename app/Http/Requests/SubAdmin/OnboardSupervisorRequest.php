<?php

namespace App\Http\Requests\SubAdmin;

use App\Http\Requests\ApiRequest;

class OnboardSupervisorRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
            'supervisorId' => ['required', 'string', 'regex:/^\d{6}$/'],
            'email' => ['required', 'string', 'email'],
            'phoneNumber' => ['required', 'string', 'regex:/^(\+\d{1,4}\s*)?\d{10}$/'],
            'addressLine' => ['required', 'string'],
            'city' => ['required', 'string'],
            'state' => ['required', 'string'],
            'pincode' => ['required', 'string', 'regex:/^\d{6}$/'],
            'routes' => ['present', 'array'],
            'routes.*' => ['nullable'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.email' => 'Invalid email format.',
            'phoneNumber.regex' => 'Invalid phone number format. Must be 10 digits, optionally preceded by a country code (e.g., +1 1234567890 or 1234567890).',
            '*.required' => 'All fields are required and must be valid strings.',
            'pincode.regex' => 'Invalid pincode format. Must be 6 digits.',
            'supervisorId.regex' => 'Invalid supervisorId format. Must be 6 digits.',
            'routes.*' => "All fields are required and must be valid. 'routes' must be an array.",
        ];
    }
}
