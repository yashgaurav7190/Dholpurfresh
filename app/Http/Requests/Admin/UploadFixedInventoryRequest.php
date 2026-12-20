<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\ApiRequest;

class UploadFixedInventoryRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'subAdminId' => ['required', 'integer'],
            'file' => ['required', 'file', 'mimes:xls,xlsx', 'max:'.config('dholpur.uploads.max_kb')],
        ];
    }

    public function messages(): array
    {
        return [
            'subAdminId.required' => 'SubAdmin and Excel file are required.',
            'file.required' => 'SubAdmin and Excel file are required.',
            'file.mimes' => 'Only Excel files are allowed!',
        ];
    }
}
