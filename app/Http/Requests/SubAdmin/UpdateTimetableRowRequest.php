<?php

namespace App\Http\Requests\SubAdmin;

use App\Http\Requests\ApiRequest;

class UpdateTimetableRowRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'row' => ['required', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'row.*' => 'A route number and row are required.',
        ];
    }
}
