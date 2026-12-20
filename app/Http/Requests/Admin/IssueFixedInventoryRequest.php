<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\ApiRequest;

class IssueFixedInventoryRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'subAdminId' => ['required', 'integer'],
            'items' => ['required', 'array'],
            'items.*.itemName' => ['required', 'string'],
            'items.*.issuedQuantity' => ['required', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'subAdminId.required' => 'subAdminId and items are required.',
            'items.required' => 'subAdminId and items are required.',
            'items.*' => 'Each item needs a name and a valid quantity.',
        ];
    }
}
