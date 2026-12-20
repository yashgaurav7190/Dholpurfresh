<?php

namespace App\Http\Requests\SubAdmin;

use App\Http\Requests\ApiRequest;

class StoreMilkReportRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'docDate' => ['required', 'date'],
            'shift' => ['required', 'in:Morning,Evening'],
            'vlcUploaderCode' => ['required', 'string'],
            'vlcName' => ['required', 'string'],
            'milkWeightLtr' => ['required', 'numeric', 'min:0'],
            'fatPercentage' => ['required', 'numeric', 'min:0'],
            'snfPercentage' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            '*.required' => 'Please fill all required fields in the form.',
            'shift.in' => "Allowed Shift values are 'Morning' or 'Evening'.",
            'docDate.date' => "Invalid date format for 'docDate'. Use YYYY-MM-DD.",
        ];
    }
}
