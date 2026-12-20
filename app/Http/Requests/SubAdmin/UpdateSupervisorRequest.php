<?php

namespace App\Http\Requests\SubAdmin;

use App\Http\Requests\ApiRequest;

class UpdateSupervisorRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:1'],
            'email' => ['sometimes', 'string', 'email'],
            'supervisorId' => ['sometimes', 'string', 'regex:/^\d{6}$/'],
            'phoneNo' => ['sometimes', 'string', 'regex:/^(?:\+91)?[6-9]\d{9}$/'],
            'address' => ['sometimes', 'nullable', 'array'],
            'address.addressLine' => ['sometimes', 'nullable', 'string'],
            'address.city' => ['sometimes', 'nullable', 'string'],
            'address.state' => ['sometimes', 'nullable', 'string'],
            'address.pincode' => ['sometimes', 'nullable', 'string', 'regex:/^\d{6}$/'],
            'addressLine' => ['sometimes', 'nullable', 'string'],
            'city' => ['sometimes', 'nullable', 'string'],
            'state' => ['sometimes', 'nullable', 'string'],
            'pincode' => ['sometimes', 'nullable', 'string', 'regex:/^\d{6}$/'],
            'supervisorRoutes' => ['sometimes', 'array'],
            'supervisorRoutes.*' => [function (string $a, mixed $v, \Closure $fail) {
                if (! is_string($v) && ! is_int($v) && ! is_float($v)) {
                    $fail('Each route must be a string or a number.');
                }
            }],
        ];
    }

    public function messages(): array
    {
        return [
            'email.email' => 'Invalid email format.',
            'supervisorId.regex' => 'Supervisor ID must be a 6-digit number.',
            'phoneNo.regex' => 'Invalid phone number format. Please enter a valid 10-digit number with or without +91.',
            'supervisorRoutes.array' => 'supervisorRoutes must be an array.',
        ];
    }
}
