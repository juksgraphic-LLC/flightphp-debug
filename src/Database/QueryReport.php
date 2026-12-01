<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Database;

/**
 * Analysis result of one request's queries.
 */
final readonly class QueryReport
{
    /**
     * Build the report.
     *
     * @param list<QueryRecord>  $records     Queries in execution order
     * @param float              $totalMs     Summed execution time
     * @param array<string, int> $repetitions Executions per repeated SQL
     * @param list<int>          $slow        Indexes of slow queries
     */
    public function __construct(
        public array $records,
        public float $totalMs,
        public array $repetitions,
        public array $slow,
    ) {
    }

    /**
     * Number of executed queries.
     *
     * @return int
     */
    public function count(): int
    {
        return count($this->records);
    }

    /**
     * Executions sharing this query's SQL.
     *
     * @param int $index Query index
     * @return int
     */
    public function repetitionsOf(int $index): int
    {
        return $this->repetitions[$this->records[$index]->sql] ?? 1;
    }

    /**
     * Whether the query is slow.
     *
     * @param int $index Query index
     * @return bool
     */
    public function isSlow(int $index): bool
    {
        return in_array($index, $this->slow, true);
    }

    /**
     * Executions beyond the first, all groups.
     *
     * @return int
     */
    public function extraExecutions(): int
    {
        return array_sum(array_map(static fn (int $n): int => $n - 1, $this->repetitions));
    }

    /**
     * Whether something deserves attention.
     *
     * @return bool
     */
    public function hasIssues(): bool
    {
        return $this->repetitions !== [] || $this->slow !== [];
    }
}
