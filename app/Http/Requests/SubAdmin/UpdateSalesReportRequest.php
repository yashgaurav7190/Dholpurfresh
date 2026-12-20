<?php

namespace App\Http\Requests\SubAdmin;

use App\Http\Requests\ApiRequest;

class UpdateSalesReportRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'itemCode' => ['sometimes', 'string'],
            'itemName' => ['sometimes', 'string'],
            'vlcUploaderCode' => ['sometimes', 'string'],
            'quantity' => ['sometimes', 'numeric', 'min:0'],
            'docDate' => ['sometimes', 'date'],
        ];
    }

    public function messages(): array
    {
        return [

        ];
    }
}
