<?php

namespace App\Services\MongoImport;

use DateTimeImmutable;
use Generator;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Driver\Manager;
use MongoDB\Driver\Query;
use MongoDB\Driver\ReadPreference;
use RuntimeException;

/**
 * Reads a live MongoDB through the ext-mongodb driver. Only find queries are
 * issued (no writes, no index changes), preferring a secondary when present.
 */
class LiveMongoSource implements MongoSource
{
    private Manager $manager;

    public function __construct(string $uri, private string $database)
    {
        if (! extension_loaded('mongodb')) {
            throw new RuntimeException('The PHP mongodb extension is required for --uri imports. Use --path with mongoexport files instead.');
        }
        if (! preg_match('/^[A-Za-z0-9_-]+$/', $database)) {
            throw new RuntimeException('Invalid database name.');
        }
        $this->manager = new Manager($uri);
    }

    public function describe(): string
    {
        return "MongoDB database {$this->database} (read-only)";
    }

    public function documents(string $collection): Generator
    {
        if (! preg_match('/^[A-Za-z0-9_-]+$/', $collection)) {
            throw new RuntimeException("Invalid collection name: {$collection}");
        }
        $cursor = $this->manager->executeQuery(
            "{$this->database}.{$collection}",
            new Query([], ['sort' => ['_id' => 1]]),
            ['readPreference' => new ReadPreference(ReadPreference::SECONDARY_PREFERRED)],
        );
        $cursor->setTypeMap(['root' => 'array', 'document' => 'array', 'array' => 'array']);
        foreach ($cursor as $doc) {
            yield self::convert($doc);
        }
    }

    private static function convert(mixed $value): mixed
    {
        return match (true) {
            $value instanceof ObjectId => (string) $value,
            $value instanceof UTCDateTime => DateTimeImmutable::createFromInterface($value->toDateTime()),
            is_array($value) => array_map([self::class, 'convert'], $value),
            is_object($value) && method_exists($value, '__toString') => (string) $value,
            default => $value,
        };
    }
}
