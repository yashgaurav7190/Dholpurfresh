<?php

namespace App\Http\Requests\SuperAdmin;

use App\Http\Requests\ApiRequest;

class UpdateRolePermissionsRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ];
    }

    public function messages(): array
    {
        return [

        ];
    }
}
