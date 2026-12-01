<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Database;

/**
 * One executed SQL query.
 */
final readonly class QueryRecord
{
    /**
     * Build a record.
     *
     * @param string      $sql      SQL with "?" placeholders
     * @param list<mixed> $bindings Raw bound values
     * @param float       $timeMs   Execution time in milliseconds
     * @param string|null $type     "read", "write" or null
     */
    public function __construct(
        public string $sql,
        public array $bindings,
        public float $timeMs,
        public ?string $type = null,
    ) {
    }

    /**
     * Build from an Eloquent log entry.
     *
     * @param array<string, mixed> $entry Entry from Connection::getQueryLog()
     * @return self
     */
    public static function fromLogEntry(array $entry): self
    {
        $type = $entry['readWriteType'] ?? null;

        return new self(
            (string) ($entry['query'] ?? ''),
            array_values((array) ($entry['bindings'] ?? [])),
            (float) ($entry['time'] ?? 0.0),
            is_string($type) ? $type : null,
        );
    }
}
