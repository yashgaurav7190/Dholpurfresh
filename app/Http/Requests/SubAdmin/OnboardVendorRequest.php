<?php

namespace App\Http\Requests\SubAdmin;

use App\Http\Requests\ApiRequest;

class OnboardVendorRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
            'vendorId' => ['required', 'string', 'regex:/^\d{6}$/'],
            'email' => ['required', 'string', 'email'],
            'phoneNumber' => ['required', 'string', 'regex:/^(\+\d{1,4}\s*)?\d{10}$/'],
            'addressLine' => ['required', 'string'],
            'city' => ['required', 'string'],
            'state' => ['required', 'string'],
            'pincode' => ['required', 'string', 'regex:/^\d{6}$/'],
            'assignedSupervisorId' => ['required', 'integer'],
            'route' => ['required', function (string $a, mixed $v, \Closure $fail) {
                if ((! is_string($v) && ! is_int($v) && ! is_float($v)) || trim((string) $v) === '') {
                    $fail('Route is required and must be a string or a number.');
                }
            }],
        ];
    }

    public function messages(): array
    {
        return [
            'assignedSupervisorId.required' => 'Please choose the supervisor this vendor is under.',
            'email.email' => 'Invalid email format.',
            'phoneNumber.regex' => 'Invalid phone number format. Must be 10 digits, optionally preceded by a country code (e.g., +1 1234567890 or 1234567890).',
            '*.required' => 'All fields are required and must be valid strings.',
            'pincode.regex' => 'Invalid pincode format. Must be 6 digits.',
            'vendorId.regex' => 'Invalid vendorId format. Must be 6 digits.',
        ];
    }
}
