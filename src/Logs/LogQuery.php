<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Logs;

use DateTimeImmutable;

/**
 * Validated log filters.
 *
 * Built from raw request input: unknown values fall
 * back to safe defaults instead of failing.
 */
final readonly class LogQuery
{
    public const array PER_PAGE = [25, 50, 100];
    public const array SOURCES = ['web', 'cli'];

    /**
     * Build the query.
     *
     * @param string|null            $level   Tracy level or null for all
     * @param string                 $search  Case-insensitive text
     * @param DateTimeImmutable|null $from    Inclusive start day
     * @param DateTimeImmutable|null $until   Inclusive end day
     * @param string|null            $source  "web", "cli" or null
     * @param int                    $page    1-based page
     * @param int                    $perPage Entries per page
     */
    public function __construct(
        public ?string $level = null,
        public string $search = '',
        public ?DateTimeImmutable $from = null,
        public ?DateTimeImmutable $until = null,
        public ?string $source = null,
        public int $page = 1,
        public int $perPage = 50,
    ) {
    }

    /**
     * Build from request input.
     *
     * @param array<string, mixed> $input Query string values
     * @return self
     */
    public static function fromArray(array $input): self
    {
        $level = (string) ($input['level'] ?? '');
        $source = (string) ($input['source'] ?? '');
        $perPage = (int) ($input['per_page'] ?? 50);

        return new self(
            in_array($level, LogDirectory::LEVELS, true) ? $level : null,
            mb_substr(trim((string) ($input['q'] ?? '')), 0, 200),
            self::day((string) ($input['from'] ?? ''), '00:00:00'),
            self::day((string) ($input['until'] ?? ''), '23:59:59'),
            in_array($source, self::SOURCES, true) ? $source : null,
            max(1, (int) ($input['page'] ?? 1)),
            in_array($perPage, self::PER_PAGE, true) ? $perPage : 50,
        );
    }

    /**
     * Whether an entry passes all filters but level.
     *
     * @param LogEntry $entry Entry to test
     * @return bool
     */
    public function matchesIgnoringLevel(LogEntry $entry): bool
    {
        if ($this->source !== null && $entry->sourceType !== $this->source) {
            return false;
        }
        if ($this->from !== null && ($entry->time === null || $entry->time < $this->from)) {
            return false;
        }
        if ($this->until !== null && ($entry->time === null || $entry->time > $this->until)) {
            return false;
        }

        return $this->search === ''
            || mb_stripos($entry->message . ' ' . $entry->source, $this->search) !== false;
    }

    /**
     * Query string for links (page excluded).
     *
     * @return array<string, string|int>
     */
    public function toArray(): array
    {
        return array_filter([
            'level' => $this->level ?? '',
            'q' => $this->search,
            'from' => $this->from?->format('Y-m-d') ?? '',
            'until' => $this->until?->format('Y-m-d') ?? '',
            'source' => $this->source ?? '',
            'per_page' => $this->perPage,
        ], static fn (string|int $value): bool => $value !== '');
    }

    /**
     * Parse a Y-m-d day.
     *
     * @param string $value Raw input
     * @param string $time  Time of day to apply
     * @return DateTimeImmutable|null
     */
    private static function day(string $value, string $time): ?DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        return DateTimeImmutable::createFromFormat('Y-m-d H:i:s', "{$value} {$time}") ?: null;
    }
}
