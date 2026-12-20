<?php

namespace App\Support;

/**
 * Routes are stored as strings but the old API returned purely numeric
 * routes as JSON numbers (Mongo kept them as Number), and the React app
 * compares them with ===. These helpers keep that contract.
 */
final class RouteValue
{
    public static function normalize(mixed $value): string
    {
        return trim((string) $value);
    }

    public static function present(?string $value): int|string|null
    {
        if ($value === null) {
            return null;
        }

        return preg_match('/^(0|[1-9]\d{0,17})$/', $value) ? (int) $value : $value;
    }

    /**
     * Sort route values: numbers ascending, then text (natural order).
     *
     * @param  list<string>  $routes
     * @return list<string>
     */
    public static function sort(array $routes, bool $textFirst = false): array
    {
        usort($routes, function (string $a, string $b) use ($textFirst) {
            $aNum = is_numeric($a);
            $bNum = is_numeric($b);
            if ($aNum && $bNum) {
                return (float) $a <=> (float) $b;
            }
            if ($aNum !== $bNum) {
                return ($aNum ? 1 : -1) * ($textFirst ? 1 : -1);
            }

            return strnatcasecmp($a, $b);
        });

        return $routes;
    }
}
