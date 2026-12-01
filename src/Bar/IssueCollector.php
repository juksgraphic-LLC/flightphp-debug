<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Bar;

use Juksgraphic\FlightDebug\Database\QueryReport;
use Throwable;
use Tracy\Helpers;

/**
 * Lists what deserves attention on a request.
 */
final class IssueCollector
{
    /**
     * Build the collector.
     *
     * @param string|null $basePath Prefix stripped from file paths
     */
    public function __construct(private readonly ?string $basePath = null)
    {
    }

    /**
     * Collect warnings, repeated and slow queries.
     *
     * @param QueryReport|null     $report   Analyzed queries, if available
     * @param array<int, string>   $sqlHtml  Highlighted SQL by query index
     * @param array<string, mixed> $warnings Tracy warnings panel data
     * @return list<array<string, mixed>>
     */
    public function collect(?QueryReport $report, array $sqlHtml, array $warnings): array
    {
        $issues = $this->warnings($warnings);

        if ($report === null) {
            return $issues;
        }

        foreach ($report->repetitions as $sql => $count) {
            $index = $this->firstIndexOf($report, $sql);
            $issues[] = [
                'type' => 'repeated',
                'title' => "Same query executed {$count}× (possible N+1)",
                'sqlHtml' => $sqlHtml[$index] ?? null,
                'count' => $count,
            ];
        }

        foreach ($report->slow as $index) {
            $issues[] = [
                'type' => 'slow',
                'title' => sprintf('Slow query: %.1f ms', $report->records[$index]->timeMs),
                'sqlHtml' => $sqlHtml[$index] ?? null,
                'count' => 1,
            ];
        }

        return $issues;
    }

    /**
     * Turn Tracy warnings into issues.
     *
     * Tracy keys are "file|line|message".
     *
     * @param array<string, mixed> $warnings Tracy warnings panel data
     * @return list<array<string, mixed>>
     */
    private function warnings(array $warnings): array
    {
        $issues = [];

        foreach ($warnings as $key => $count) {
            [$file, $line, $message] = array_pad(explode('|', (string) $key, 3), 3, '');
            $line = (int) $line;

            $issues[] = [
                'type' => 'warning',
                'title' => $message,
                'location' => $this->relative($file) . ($line > 0 ? ':' . $line : ''),
                'editor' => $this->editorUri($file, $line),
                'count' => (int) $count,
            ];
        }

        return $issues;
    }

    /**
     * First query index using this SQL.
     *
     * @param QueryReport $report Analyzed queries
     * @param string      $sql    SQL with placeholders
     * @return int
     */
    private function firstIndexOf(QueryReport $report, string $sql): int
    {
        foreach ($report->records as $index => $record) {
            if ($record->sql === $sql) {
                return $index;
            }
        }

        return 0;
    }

    /**
     * Path relative to the project.
     *
     * @param string $file Absolute file path
     * @return string
     */
    private function relative(string $file): string
    {
        $base = $this->basePath !== null ? rtrim($this->basePath, '/\\') . DIRECTORY_SEPARATOR : null;

        return $base !== null && str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }

    /**
     * Tracy editor link, if configured.
     *
     * @param string $file Absolute file path
     * @param int    $line Line number
     * @return string|null
     */
    private function editorUri(string $file, int $line): ?string
    {
        if ($file === '') {
            return null;
        }

        try {
            return Helpers::editorUri($file, $line > 0 ? $line : null);
        } catch (Throwable) {
            return null;
        }
    }
}
