<?php

namespace App\Http\Requests;

/** A CSV or Excel sheet of accounts to onboard in bulk. */
class ImportUsersRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:csv,xls,xlsx', 'max:'.config('dholpur.uploads.max_kb')],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'No file uploaded',
            'file.extensions' => 'Only CSV or Excel files (.csv, .xls, .xlsx) are allowed.',
        ];
    }
}
