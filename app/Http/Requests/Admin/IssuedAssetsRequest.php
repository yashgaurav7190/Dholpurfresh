<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\ApiRequest;

class IssuedAssetsRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'subAdminId' => ['required_without:_id', 'integer'],
            '_id' => ['required_without:subAdminId', 'integer'],
            'ekoDps' => ['nullable', 'integer', 'min:0'],
            'bondKanha' => ['nullable', 'integer', 'min:0'],
            'ekoBond' => ['nullable', 'integer', 'min:0'],
            'ewsPlatform' => ['nullable', 'integer', 'min:0'],
            'ewsDisplay' => ['nullable', 'integer', 'min:0'],
            'battery' => ['nullable', 'integer', 'min:0'],
            'solarPanel' => ['nullable', 'integer', 'min:0'],
            'controller' => ['nullable', 'integer', 'min:0'],
            'aluCan' => ['nullable', 'integer', 'min:0'],
            'aluLid' => ['nullable', 'integer', 'min:0'],
            'ssCan' => ['nullable', 'integer', 'min:0'],
            'ssLid' => ['nullable', 'integer', 'min:0'],
            'pvcCan' => ['nullable', 'integer', 'min:0'],
            'pvcLid' => ['nullable', 'integer', 'min:0'],
            'charger12V' => ['nullable', 'integer', 'min:0'],
            'keyboard' => ['nullable', 'integer', 'min:0'],
            'ssPlunger' => ['nullable', 'integer', 'min:0'],
            'stirrer' => ['nullable', 'integer', 'min:0'],
            'thermalPrinter' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'subAdminId.required_without' => 'subAdminId is required.',
            '_id.required_without' => 'Asset report ID is required for update.',
            '*.integer' => 'Asset quantities must be whole numbers.',
            '*.min' => 'Asset quantities must be zero or a positive number.',
        ];
    }
}
