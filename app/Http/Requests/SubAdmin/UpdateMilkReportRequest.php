<?php

namespace App\Http\Requests\SubAdmin;

use App\Http\Requests\ApiRequest;

class UpdateMilkReportRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'docDate' => ['sometimes', 'date'],
            'shift' => ['sometimes', 'in:Morning,Evening'],
            'vlcUploaderCode' => ['sometimes', 'string', 'min:1'],
            'vlcName' => ['sometimes', 'string', 'min:1'],
            'milkWeightLtr' => ['sometimes', 'numeric', 'min:0'],
            'fatPercentage' => ['sometimes', 'numeric', 'min:0'],
            'snfPercentage' => ['sometimes', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'shift.in' => "Allowed Shift values are 'Morning' or 'Evening'.",
        ];
    }
}
