<?php

namespace App\Http\Requests\SubAdmin;

use App\Http\Requests\ApiRequest;

class UseFixedInventoryRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'itemName' => ['required', 'string'],
            'quantity' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            '*' => 'Item name and a positive quantity are required.',
        ];
    }
}
