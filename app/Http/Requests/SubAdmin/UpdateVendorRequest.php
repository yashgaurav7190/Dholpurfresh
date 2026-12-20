<?php

namespace App\Http\Requests\SubAdmin;

use App\Http\Requests\ApiRequest;

class UpdateVendorRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:1'],
            'email' => ['sometimes', 'string', 'email'],
            'vendorId' => ['sometimes', 'string', 'regex:/^\d{6}$/'],
            'phoneNo' => ['sometimes', 'string', 'regex:/^(\d{10}|\+91\d{10})$/'],
            'address' => ['sometimes', 'nullable', 'array'],
            'address.addressLine' => ['sometimes', 'nullable', 'string'],
            'address.city' => ['sometimes', 'nullable', 'string'],
            'address.state' => ['sometimes', 'nullable', 'string'],
            'address.pincode' => ['sometimes', 'nullable', 'string', 'regex:/^\d{6}$/'],
            'addressLine' => ['sometimes', 'nullable', 'string'],
            'city' => ['sometimes', 'nullable', 'string'],
            'state' => ['sometimes', 'nullable', 'string'],
            'pincode' => ['sometimes', 'nullable', 'string', 'regex:/^\d{6}$/'],
            'assignedSupervisorId' => ['sometimes', 'nullable', 'integer'],
            'route' => ['sometimes', function (string $a, mixed $v, \Closure $fail) {
                if ((! is_string($v) && ! is_int($v) && ! is_float($v)) || trim((string) $v) === '') {
                    $fail('Route must be a string or number.');
                }
            }],
        ];
    }

    public function messages(): array
    {
        return [
            'email.email' => 'Invalid email format.',
            'vendorId.regex' => 'Vendor ID must be exactly 6 digits.',
            'phoneNo.regex' => 'Phone Number must be 10 digits or in the format +91XXXXXXXXXX.',
        ];
    }
}
