<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Logs;

use Juksgraphic\FlightDebug\DebugConfig;
use Juksgraphic\FlightDebug\Redactor;

/**
 * Read-only explorer of Tracy logs.
 *
 * Merges all level files newest first. Only the last
 * $linesPerFile lines of each file are scanned, so huge
 * files never fill memory; the result says when it happens.
 */
final class LogReader
{
    /**
     * Build the reader.
     *
     * @param LogDirectory      $directory    Whitelisted log files
     * @param LogLineParser     $parser       Line parser
     * @param ReverseLineReader $lines        Backwards file reader
     * @param int               $linesPerFile Scan window per file
     */
    public function __construct(
        private readonly LogDirectory $directory,
        private readonly LogLineParser $parser,
        private readonly ReverseLineReader $lines = new ReverseLineReader(),
        private readonly int $linesPerFile = 5000,
    ) {
    }

    /**
     * Build a reader for a directory.
     *
     * @param string      $path   Tracy log directory
     * @param DebugConfig $config Sensitive keys and project root
     * @return self
     */
    public static function forDirectory(string $path, DebugConfig $config = new DebugConfig()): self
    {
        $directory = new LogDirectory($path);
        $parser = new LogLineParser(new Redactor($config->sensitiveKeys(), 500), $directory, $config->basePath);

        return new self($directory, $parser);
    }

    /**
     * Logged exceptions with titles, newest first.
     *
     * @return list<array{hash: string, level: string, time: string, name: string, tracyName: string|null, size: int, title: string}>
     */
    public function exceptions(): array
    {
        return array_map(
            fn (array $item): array => $item + ['title' => $this->title($item['name'])],
            $this->directory->exceptions(),
        );
    }

    /**
     * Redacted <title> of an exception page.
     *
     * Reads the first 8 KB only.
     *
     * @param string $name Whitelisted file name
     * @return string
     */
    private function title(string $name): string
    {
        $file = $this->directory->resolve($name);
        $head = $file !== null ? (string) @file_get_contents($file, false, null, 0, 8192) : '';

        if (preg_match('#<title>(.*?)</title>#is', $head, $m) !== 1) {
            return $name;
        }

        $title = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $title !== '' ? $this->parser->redact($title) : $name;
    }

    /**
     * Whitelisted exception file path.
     *
     * @param string $name File name from a request
     * @return string|null
     */
    public function exceptionFile(string $name): ?string
    {
        return $this->directory->resolve($name);
    }

    /**
     * Filtered, paginated entries.
     *
     * @param LogQuery $query Filters and page
     * @return LogResult
     */
    public function read(LogQuery $query): LogResult
    {
        $matches = [];
        $counts = array_fill_keys(LogDirectory::LEVELS, 0);
        $truncated = false;

        foreach ($this->directory->levelFiles() as $level => $file) {
            $chunk = $this->lines->read($file, $this->linesPerFile);
            $truncated = $truncated || $chunk['truncated'];

            foreach ($chunk['lines'] as $line) {
                $entry = $this->parser->parse($line, $level);
                if (! $query->matchesIgnoringLevel($entry)) {
                    continue;
                }
                $counts[$level]++;
                if ($query->level === null || $query->level === $level) {
                    $matches[] = $entry;
                }
            }
        }

        usort($matches, static fn (LogEntry $a, LogEntry $b): int => ($b->time?->getTimestamp() ?? 0) <=> ($a->time?->getTimestamp() ?? 0));

        $pages = max(1, (int) ceil(count($matches) / $query->perPage));
        $page = min($query->page, $pages);

        return new LogResult(
            array_slice($matches, ($page - 1) * $query->perPage, $query->perPage),
            count($matches),
            $counts,
            $page,
            $query->perPage,
            $truncated,
            $this->linesPerFile,
        );
    }
}
