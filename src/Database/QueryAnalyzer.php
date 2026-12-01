<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Database;

/**
 * Computes totals, repeated and slow queries.
 */
final class QueryAnalyzer
{
    /**
     * Build the analyzer.
     *
     * @param float $slowQueryMs Slow query threshold in milliseconds
     */
    public function __construct(private readonly float $slowQueryMs)
    {
    }

    /**
     * Analyze the request's queries.
     *
     * Same SQL run twice or more hints N+1.
     *
     * @param list<QueryRecord> $records Queries in execution order
     * @return QueryReport
     */
    public function analyze(array $records): QueryReport
    {
        $counts = [];
        $slow = [];
        $total = 0.0;

        foreach ($records as $index => $record) {
            $counts[$record->sql] = ($counts[$record->sql] ?? 0) + 1;
            $total += $record->timeMs;

            if ($record->timeMs >= $this->slowQueryMs) {
                $slow[] = $index;
            }
        }

        $repetitions = array_filter($counts, static fn (int $count): bool => $count > 1);

        return new QueryReport($records, $total, $repetitions, $slow);
    }
}
