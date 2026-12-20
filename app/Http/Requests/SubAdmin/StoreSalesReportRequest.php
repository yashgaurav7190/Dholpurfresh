<?php

namespace App\Http\Requests\SubAdmin;

use App\Http\Requests\ApiRequest;

class StoreSalesReportRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'itemCode' => ['required'],
            'itemName' => ['required'],
            'vlcUploaderCode' => ['required'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'docDate' => ['required'],
        ];
    }

    public function messages(): array
    {
        return [
            '*' => 'All fields (itemCode, itemName, vlcUploaderCode, quantity, docDate) are required.',
        ];
    }
}
