<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Logs;

use DateTimeImmutable;

/**
 * One parsed, redacted log line.
 */
final readonly class LogEntry
{
    /**
     * Build an entry.
     *
     * @param string                 $level         Tracy level (file name)
     * @param DateTimeImmutable|null $time          Null when unparsable
     * @param string                 $message       Redacted message
     * @param string                 $source        Redacted URL or CLI command
     * @param string                 $sourceType    "web", "cli" or "unknown"
     * @param string|null            $exceptionFile Linked exception page, if it exists
     * @param bool                   $parsed        False for malformed lines (shown raw)
     */
    public function __construct(
        public string $level,
        public ?DateTimeImmutable $time,
        public string $message,
        public string $source,
        public string $sourceType,
        public ?string $exceptionFile,
        public bool $parsed,
    ) {
    }
}
