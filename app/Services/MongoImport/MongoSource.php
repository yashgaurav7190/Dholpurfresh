<?php

namespace App\Services\MongoImport;

use Generator;

/**
 * Read-only access to the legacy MongoDB data. Implementations yield plain
 * PHP arrays in which ObjectIds are 24-char strings and dates are
 * DateTimeImmutable instances.
 */
interface MongoSource
{
    /** @return Generator<int, array<string, mixed>> */
    public function documents(string $collection): Generator;

    public function describe(): string;
}
