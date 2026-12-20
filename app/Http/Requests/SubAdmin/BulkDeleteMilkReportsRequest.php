<?php

namespace App\Http\Requests\SubAdmin;

use App\Http\Requests\ApiRequest;

class BulkDeleteMilkReportsRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'date' => ['required', 'date'],
            'shift' => ['required', 'in:Morning,Evening,All'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.required' => 'Date is required for bulk delete.',
            'date.date' => "Invalid 'date' format.",
            'shift.*' => "Shift must be 'Morning', 'Evening' or 'All'.",
        ];
    }
}
