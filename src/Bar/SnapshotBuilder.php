<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Bar;

use Closure;
use flight\Engine;
use Juksgraphic\FlightDebug\Database\QueryAnalyzer;
use Juksgraphic\FlightDebug\Database\QueryFormatter;
use Juksgraphic\FlightDebug\Database\QueryLogReader;
use Juksgraphic\FlightDebug\Database\QueryReport;
use Juksgraphic\FlightDebug\Database\SqlHighlighter;
use Juksgraphic\FlightDebug\Http\RequestReader;
use Juksgraphic\FlightDebug\Redactor;
use Throwable;
use Tracy\Debugger;

/**
 * Builds one redacted snapshot per request.
 *
 * Reads existing sources only. A failing source is
 * listed in "unavailable" instead of breaking the page.
 */
final class SnapshotBuilder
{
    /** @var list<array{source: string, message: string}> */
    private array $unavailable = [];

    /**
     * Build the snapshot builder.
     *
     * @param Engine         $app         Flight application
     * @param QueryLogReader $queries     Eloquent query source
     * @param QueryAnalyzer  $analyzer    Totals and warnings
     * @param QueryFormatter $formatter   Redacted SQL output
     * @param SqlHighlighter $highlighter SQL to highlighted HTML
     * @param RequestReader  $request     Redacted request sections
     * @param Redactor       $redactor    Masks sensitive values
     * @param ValueRenderer  $values      Values to escaped HTML
     * @param IssueCollector $issues      Issues list
     */
    public function __construct(
        private readonly Engine $app,
        private readonly QueryLogReader $queries,
        private readonly QueryAnalyzer $analyzer,
        private readonly QueryFormatter $formatter,
        private readonly SqlHighlighter $highlighter,
        private readonly RequestReader $request,
        private readonly Redactor $redactor,
        private readonly ValueRenderer $values,
        private readonly IssueCollector $issues,
    ) {
    }

    /**
     * Build the snapshot as plain data.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $this->unavailable = [];
        $sections = $this->guard('request', fn (): array => $this->request->sections($_SERVER)) ?? [];
        $report = $this->guard('queries', fn (): QueryReport => $this->analyzer->analyze($this->queries->records()));
        $queries = $report !== null ? $this->guard('queries', fn (): array => $this->queries($report)) : null;
        $sqlHtml = array_column($queries['items'] ?? [], 'html');

        return [
            'summary' => $this->summary($sections['Summary'] ?? []),
            'queries' => $queries,
            'request' => $this->guard('request', fn (): array => $this->requestTab($sections)) ?? ['sections' => [], 'empty' => [], 'masked' => 0],
            'app' => $this->guard('app', fn (): array => $this->appTab()) ?? ['rows' => [], 'masked' => 0],
            'issues' => $this->guard('issues', fn (): array => $this->issues->collect($report, $sqlHtml, $this->tracyData('Tracy:warnings'))) ?? [],
            'dumps' => count($this->tracyData('Tracy:dumps')),
            'meta' => ['php' => PHP_VERSION, 'tracy' => Debugger::Version],
            'unavailable' => $this->unavailable,
        ];
    }

    /**
     * Compact summary for htmx headers.
     *
     * @param array<string, mixed> $snapshot Output of build()
     * @return array<string, mixed>
     */
    public function compact(array $snapshot): array
    {
        $summary = $snapshot['summary'];

        return [
            'method' => $summary['method'],
            'path' => mb_substr((string) $summary['path'], 0, 200),
            'status' => $summary['status'],
            'ms' => $summary['durationMs'],
            'queries' => $snapshot['queries']['count'] ?? null,
            'issues' => count($snapshot['issues']),
        ];
    }

    /**
     * Route, status, timing and memory.
     *
     * @param array<string, mixed> $summary Redacted request summary
     * @return array<string, mixed>
     */
    private function summary(array $summary): array
    {
        $start = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));

        return [
            'method' => (string) ($summary['Method'] ?? ''),
            'path' => (string) ($summary['URL'] ?? ''),
            'route' => (string) ($summary['Route'] ?? 'none'),
            'htmx' => (string) ($summary['HTMX'] ?? 'no'),
            'status' => $this->app->response()->status(),
            'durationMs' => round((microtime(true) - $start) * 1000, 1),
            'memoryMb' => round(memory_get_peak_usage() / 1_048_576, 1),
        ];
    }

    /**
     * Query items with highlighted SQL.
     *
     * @param QueryReport $report Analyzed queries
     * @return array<string, mixed>
     */
    private function queries(QueryReport $report): array
    {
        $items = [];

        foreach ($report->records as $index => $record) {
            $items[] = [
                'n' => $index + 1,
                'ms' => round($record->timeMs, 2),
                'html' => $this->highlighter->highlight($this->formatter->format($record)),
                'repeats' => $report->repetitionsOf($index),
                'slow' => $report->isSlow($index),
            ];
        }

        return [
            'count' => $report->count(),
            'totalMs' => round($report->totalMs, 2),
            'repeatedExtra' => $report->extraExecutions(),
            'slowCount' => count($report->slow),
            'items' => $items,
        ];
    }

    /**
     * Request sections as rendered rows.
     *
     * @param array<string, array<array-key, mixed>> $sections Redacted sections
     * @return array<string, mixed>
     */
    private function requestTab(array $sections): array
    {
        $filled = [];
        $empty = [];

        foreach ($sections as $title => $rows) {
            if ($rows === []) {
                $empty[] = $title;

                continue;
            }

            $filled[] = ['title' => $title, 'rows' => $this->rows($rows)];
        }

        return ['sections' => $filled, 'empty' => $empty, 'masked' => Redactor::countMasked($sections)];
    }

    /**
     * Flight variables as rendered rows.
     *
     * @return array<string, mixed>
     */
    private function appTab(): array
    {
        $vars = (array) $this->app->get(null);
        ksort($vars, SORT_NATURAL);
        $vars = $this->redactor->redact($vars);

        return ['rows' => $this->rows($vars), 'masked' => Redactor::countMasked($vars)];
    }

    /**
     * Key and rendered value pairs.
     *
     * @param array<array-key, mixed> $values Redacted values
     * @return list<array{key: string, html: string}>
     */
    private function rows(array $values): array
    {
        $rows = [];

        foreach ($values as $key => $value) {
            $rows[] = ['key' => (string) $key, 'html' => $this->values->render($value)];
        }

        return $rows;
    }

    /**
     * Data of a Tracy default panel.
     *
     * @param string $panelId Tracy panel id
     * @return array<array-key, mixed>
     */
    private function tracyData(string $panelId): array
    {
        try {
            $panel = Debugger::getBar()->getPanel($panelId);
            $data = $panel !== null && property_exists($panel, 'data') ? $panel->data : null;
        } catch (Throwable) {
            return [];
        }

        return is_array($data) ? $data : [];
    }

    /**
     * Run a source, record failures.
     *
     * @template T
     * @param string        $source Source name shown to the user
     * @param Closure(): T  $read   Source reader
     * @return T|null
     */
    private function guard(string $source, Closure $read): mixed
    {
        try {
            return $read();
        } catch (Throwable $e) {
            $this->unavailable[] = ['source' => $source, 'message' => get_debug_type($e) . ': ' . $e->getMessage()];

            return null;
        }
    }
}
