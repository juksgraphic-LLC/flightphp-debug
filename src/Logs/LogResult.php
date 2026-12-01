<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Logs;

/**
 * One page of log entries.
 */
final readonly class LogResult
{
    /**
     * Build the result.
     *
     * @param list<LogEntry>     $entries      Entries of this page
     * @param int                $total        Matching entries (scanned window)
     * @param array<string, int> $levelCounts  Matches per level, level filter ignored
     * @param int                $page         Current page
     * @param int                $perPage      Entries per page
     * @param bool               $truncated    A file had more lines than scanned
     * @param int                $linesPerFile Scan window per file
     */
    public function __construct(
        public array $entries,
        public int $total,
        public array $levelCounts,
        public int $page,
        public int $perPage,
        public bool $truncated,
        public int $linesPerFile,
    ) {
    }

    /**
     * Number of pages.
     *
     * @return int
     */
    public function totalPages(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }
}
