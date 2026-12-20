<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\ApiRequest;

class RouteRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'route' => ['required', function (string $a, mixed $v, \Closure $fail) {
                if ((! is_string($v) && ! is_int($v) && ! is_float($v)) || trim((string) $v) === '') {
                    $fail('Route is required and must be a string or a number.');
                }
            }],
        ];
    }

    public function messages(): array
    {
        return [
            'route.required' => 'Route value is required.',
        ];
    }
}
