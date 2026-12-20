<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Base request: authorization is handled by route middleware and policies,
 * and validation failures answer 400 with `message`/`error` (what the React
 * screens read) plus Laravel's per-field `errors`.
 */
abstract class ApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function failedValidation(Validator $validator): void
    {
        $first = $validator->errors()->first();

        throw new HttpResponseException(response()->json([
            'message' => $first,
            'error' => $first,
            'errors' => $validator->errors(),
        ], 400));
    }

    /** Trim strings and lower-case the email before validating. */
    protected function prepareForValidation(): void
    {
        $clean = [];
        foreach ($this->all() as $key => $value) {
            if (is_string($value)) {
                $clean[$key] = $key === 'email' ? strtolower(trim($value)) : trim($value);
            }
        }
        $this->merge($clean);
    }
}
