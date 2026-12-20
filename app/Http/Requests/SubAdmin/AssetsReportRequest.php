<?php

namespace App\Http\Requests\SubAdmin;

use App\Http\Requests\ApiRequest;

class AssetsReportRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'vlcCode' => ['required'],
            'rtNo' => ['nullable'],
            'vlcName' => ['nullable', 'string'],
            'remark' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'vlcCode.required' => 'vlcCode is required',
        ];
    }
}
