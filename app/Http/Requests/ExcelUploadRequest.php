<?php

namespace App\Http\Requests;

class ExcelUploadRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xls,xlsx', 'max:'.config('dholpur.uploads.max_kb')],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'No file uploaded',
            'file.mimes' => 'Only Excel files are allowed!',
        ];
    }
}
