<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Logs;

use DateTimeImmutable;
use Juksgraphic\FlightDebug\Redactor;

/**
 * Parses Tracy log lines.
 *
 * Format: "[Y-m-d H-i-s] message  @  source  @@  exception-file.html"
 * Malformed lines are kept as raw messages, never dropped.
 */
final class LogLineParser
{
    private const string PATTERN = '/^\[(\d{4}-\d{2}-\d{2} \d{2}-\d{2}-\d{2})\] (.*?)\s+@\s+(.*?)(?:\s+@@\s+(\S+))?\s*$/s';

    /**
     * Build the parser.
     *
     * @param Redactor     $redactor  Masks secrets in text
     * @param LogDirectory $directory Checks linked exception files
     * @param string|null  $basePath  Project root stripped from paths
     */
    public function __construct(
        private readonly Redactor $redactor,
        private readonly LogDirectory $directory,
        private readonly ?string $basePath = null,
    ) {
    }

    /**
     * Mask secrets, shorten project paths.
     *
     * @param string $text Raw text
     * @return string
     */
    public function redact(string $text): string
    {
        if ($this->basePath !== null && $this->basePath !== '') {
            $text = str_replace(rtrim($this->basePath, '/\\') . DIRECTORY_SEPARATOR, '', $text);
        }

        return $this->redactor->redactText($text);
    }

    /**
     * Parse one line.
     *
     * @param string $line  Raw log line
     * @param string $level Level from the file name
     * @return LogEntry
     */
    public function parse(string $line, string $level): LogEntry
    {
        if (preg_match(self::PATTERN, $line, $m) !== 1) {
            return new LogEntry($level, null, $this->redact($line), '', 'unknown', null, false);
        }

        [, $date, $message, $source] = $m;
        $file = $m[4] ?? '';

        return new LogEntry(
            $level,
            DateTimeImmutable::createFromFormat('Y-m-d H-i-s', $date) ?: null,
            $this->redact($message),
            $this->redact($source),
            str_starts_with($source, 'CLI') ? 'cli' : (str_contains($source, '://') ? 'web' : 'unknown'),
            $file !== '' && $this->directory->isExceptionFile($file) ? $file : null,
            true,
        );
    }
}
