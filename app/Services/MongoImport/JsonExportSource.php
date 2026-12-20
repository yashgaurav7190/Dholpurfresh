<?php

namespace App\Services\MongoImport;

use DateTimeImmutable;
use Generator;
use RuntimeException;

/**
 * Reads `mongoexport` output: one <collection>.json file per collection,
 * either a JSON array (--jsonArray) or one document per line, in canonical
 * or relaxed Extended JSON.
 *
 *   mongoexport --uri="$MONGODB_URI" --collection=users --out=users.json
 */
class JsonExportSource implements MongoSource
{
    public function __construct(private string $directory)
    {
        if (! is_dir($directory)) {
            throw new RuntimeException("Export directory not found: {$directory}");
        }
    }

    public function describe(): string
    {
        return "JSON export directory {$this->directory}";
    }

    public function documents(string $collection): Generator
    {
        $file = rtrim($this->directory, '/')."/{$collection}.json";
        if (! is_file($file)) {
            return;
        }

        $handle = fopen($file, 'rb');
        $first = '';
        while (! feof($handle) && ($first = ltrim((string) fgets($handle))) === '') {
            // skip leading blank lines
        }

        if (str_starts_with($first, '[')) {
            fclose($handle);
            $docs = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            foreach ($docs as $doc) {
                yield self::decode($doc);
            }

            return;
        }

        $line = $first;
        do {
            $line = trim($line);
            if ($line !== '') {
                yield self::decode(json_decode($line, true, 512, JSON_THROW_ON_ERROR));
            }
        } while (($line = fgets($handle)) !== false);
        fclose($handle);
    }

    /** Convert Extended JSON wrappers into PHP values. */
    public static function decode(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (count($value) === 1) {
            $key = array_key_first($value);
            $inner = $value[$key];
            switch ($key) {
                case '$oid':
                    return (string) $inner;
                case '$date':
                    if (is_array($inner) && isset($inner['$numberLong'])) {
                        return (new DateTimeImmutable('@'.intdiv((int) $inner['$numberLong'], 1000)));
                    }

                    return is_numeric($inner) ? new DateTimeImmutable('@'.intdiv((int) $inner, 1000)) : new DateTimeImmutable((string) $inner);
                case '$numberInt':
                case '$numberLong':
                    return (int) $inner;
                case '$numberDouble':
                case '$numberDecimal':
                    return (float) $inner;
            }
        }

        return array_map([self::class, 'decode'], $value);
    }
}
