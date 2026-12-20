<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\ApiRequest;

class UpdateSubAdminRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:1'],
            'nickName' => ['sometimes', 'string'],
            'email' => ['sometimes', 'string', 'email'],
            'phoneNo' => ['sometimes', 'string', 'regex:/^(\+\d{1,4}\s*)?\d{10}$/'],
            'zoneIds' => ['sometimes', 'array', 'min:1'],
            'zoneIds.*' => ['integer', 'distinct', 'exists:zones,id,deleted_at,NULL'],
            'address' => ['sometimes', 'nullable', 'array'],
            'address.addressLine' => ['sometimes', 'nullable', 'string'],
            'address.city' => ['sometimes', 'nullable', 'string'],
            'address.state' => ['sometimes', 'nullable', 'string'],
            'address.pincode' => ['sometimes', 'nullable', 'string', 'regex:/^\d{6}$/'],
            'addressLine' => ['sometimes', 'nullable', 'string'],
            'city' => ['sometimes', 'nullable', 'string'],
            'state' => ['sometimes', 'nullable', 'string'],
            'pincode' => ['sometimes', 'nullable', 'string', 'regex:/^\d{6}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'zoneIds.min' => 'A Sub Admin must have at least one zone.',
            'zoneIds.*.exists' => 'A selected zone no longer exists.',
            'email.email' => 'Invalid email format.',
        ];
    }
}
