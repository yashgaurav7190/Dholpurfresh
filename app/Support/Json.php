<?php

namespace App\Support;

use DateTimeInterface;

/**
 * Date formats matching what Mongoose serialised, so the React app's date
 * handling keeps working unchanged.
 */
final class Json
{
    /** ISO-8601 UTC with milliseconds, e.g. 2025-09-08T10:15:00.000Z */
    public static function iso(?DateTimeInterface $date): ?string
    {
        return $date ? \Carbon\CarbonImmutable::instance($date)->utc()->format('Y-m-d\TH:i:s.v\Z') : null;
    }

    /** Calendar date, e.g. 2025-09-08 */
    public static function date(?DateTimeInterface $date): ?string
    {
        return $date?->format('Y-m-d');
    }
}
