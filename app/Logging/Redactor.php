<?php

namespace App\Logging;

use Illuminate\Http\UploadedFile;

/** Makes request input safe and short enough to log: no passwords, codes or tokens. */
class Redactor
{
    /** Hidden when the field name contains one of these… */
    private const CONTAINS = ['password', 'otp', 'token', 'secret', 'credential', 'challenge', 'authorization'];

    /** …or is exactly one of these (so vlcUploaderCode stays readable). */
    private const EXACT = ['code', 'recoverycode', 'recoverycodes'];

    private const MAX_ITEMS = 50;

    private const MAX_LENGTH = 300;

    public static function clean(array $input, int $depth = 0): array
    {
        $clean = [];
        foreach ($input as $key => $value) {
            if (count($clean) >= self::MAX_ITEMS) {
                $clean['…'] = (count($input) - self::MAX_ITEMS).' more';
                break;
            }
            $clean[$key] = match (true) {
                self::isSecret((string) $key) => '[hidden]',
                $value instanceof UploadedFile => ['file' => $value->getClientOriginalName(), 'bytes' => $value->isValid() ? $value->getSize() : null],
                is_array($value) => $depth >= 4 ? '[…]' : self::clean($value, $depth + 1),
                is_string($value) => mb_strimwidth($value, 0, self::MAX_LENGTH, '…'),
                default => $value,
            };
        }

        return $clean;
    }

    private static function isSecret(string $key): bool
    {
        $key = strtolower(str_replace(['_', '-'], '', $key));

        return in_array($key, self::EXACT, true)
            || array_any(self::CONTAINS, fn ($word) => str_contains($key, $word));
    }
}
