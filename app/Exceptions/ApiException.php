<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * A business-rule failure with an HTTP status and a JSON body in the shape
 * the React app already reads (`message` and `error`, plus optional extra keys such as
 * `detailedErrors` or `conflicts`).
 */
class ApiException extends Exception
{
    /** @param array<string, mixed> $extra */
    public function __construct(string $message, public readonly int $status = 400, public readonly array $extra = [])
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'error' => $this->getMessage(), ...$this->extra], $this->status);
    }
}
