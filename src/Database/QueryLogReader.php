<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Database;

use Illuminate\Database\Connection;

/**
 * Reads Eloquent's query log, never collects.
 *
 * APM may flush the log after the response is sent,
 * before Tracy renders its bar. A snapshot is therefore
 * taken just before sending, then merged at render time.
 */
final class QueryLogReader
{
    /** @var list<array<string, mixed>>|null */
    private ?array $snapshot = null;

    /**
     * Build the reader.
     *
     * @param Connection $connection Eloquent connection to read
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Turn on Eloquent's native query log.
     *
     * @return void
     */
    public function enable(): void
    {
        if ($this->connection->logging() === false) {
            $this->connection->enableQueryLog();
        }
    }

    /**
     * Copy the log before it is flushed.
     *
     * @return void
     */
    public function capture(): void
    {
        $this->snapshot = $this->connection->getQueryLog();
    }

    /**
     * All queries of the current request.
     *
     * @return list<QueryRecord>
     */
    public function records(): array
    {
        return array_map(
            QueryRecord::fromLogEntry(...),
            $this->merge($this->connection->getQueryLog()),
        );
    }

    /**
     * Combine snapshot and live log without duplicates.
     *
     * @param list<array<string, mixed>> $live Current log content
     * @return list<array<string, mixed>>
     */
    private function merge(array $live): array
    {
        if ($this->snapshot === null || $this->snapshot === []) {
            return $live;
        }

        // Log not flushed: live already contains the snapshot
        if (array_slice($live, 0, count($this->snapshot)) == $this->snapshot) {
            return $live;
        }

        // Log flushed: live only holds later queries
        return [...$this->snapshot, ...$live];
    }
}
