<?php

namespace App\Http\Requests\SuperAdmin;

use App\Http\Requests\ApiRequest;

class SystemLogRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'module' => ['nullable', 'regex:/\A[a-z0-9-]{1,50}\z/'],
            'level' => ['nullable', 'in:DEBUG,INFO,NOTICE,WARNING,ERROR,CRITICAL,ALERT,EMERGENCY'],
            'search' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
