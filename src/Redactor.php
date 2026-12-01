<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug;

use BackedEnum;
use Closure;
use DateTimeInterface;
use UnitEnum;

/**
 * Single place masking sensitive values.
 */
final class Redactor
{
    public const string MASK = '••••••';

    /** @var array<string, true> */
    private array $keys;

    /**
     * Build the redactor.
     *
     * @param string[] $sensitiveKeys Lowercased keys to mask
     * @param int      $maxLength     Truncate strings beyond this length
     * @param int      $maxDepth      Nested array levels kept
     * @param int      $maxItems      Array items kept per level
     */
    public function __construct(
        array $sensitiveKeys,
        private readonly int $maxLength = 100,
        private readonly int $maxDepth = 5,
        private readonly int $maxItems = 100,
    ) {
        $this->keys = array_fill_keys(array_map($this->normalize(...), $sensitiveKeys), true);
    }

    /**
     * Tell whether a key is sensitive.
     *
     * Matches the whole name or one "_" or "-" segment.
     *
     * @param string|null $key Column, header or array key
     * @return bool
     */
    public function isSensitive(?string $key): bool
    {
        if ($key === null) {
            return false;
        }

        $name = $this->normalize($key);

        if ($name === '') {
            return false;
        }

        if (isset($this->keys[$name])) {
            return true;
        }

        foreach (explode('_', $name) as $segment) {
            if ($segment !== '' && isset($this->keys[$segment])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return a display-safe value.
     *
     * @param string|null $key   Related column, if known
     * @param mixed       $value Raw value
     * @return int|float|string|bool|null
     */
    public function value(?string $key, mixed $value): int|float|string|bool|null
    {
        if ($this->isSensitive($key)) {
            return self::MASK;
        }

        $scalar = $this->toScalar($value);

        return is_string($scalar) ? $this->truncate($scalar) : $scalar;
    }

    /**
     * Redact an array recursively.
     *
     * @param array<array-key, mixed> $data  Raw data
     * @param int                     $depth Current nesting level
     * @return array<array-key, mixed>
     */
    public function redact(array $data, int $depth = 0): array
    {
        $safe = [];
        $count = 0;

        foreach ($data as $key => $value) {
            if (++$count > $this->maxItems) {
                $safe['…'] = (count($data) - $this->maxItems) . ' more items';

                break;
            }

            $safe[$key] = $this->redactEntry((string) $key, $value, $depth);
        }

        return $safe;
    }

    /**
     * Mask "key=value" pairs in free text.
     *
     * Covers query strings in URLs and log messages,
     * e.g. "?token=abc" or "password=secret".
     *
     * @param string $text Free text such as a log line
     * @return string
     */
    public function redactText(string $text): string
    {
        return (string) preg_replace_callback(
            '/(?<![\w.-])([\w.\-\[\]]+)=([^&\s"\'<>]+)/u',
            fn (array $m): string => $this->isSensitive(rtrim($m[1], '[]')) ? $m[1] . '=' . self::MASK : $m[0],
            $text,
        );
    }

    /**
     * Count masked values in redacted data.
     *
     * @param array<array-key, mixed> $data Output of redact()
     * @return int
     */
    public static function countMasked(array $data): int
    {
        $count = 0;
        array_walk_recursive($data, static function (mixed $value) use (&$count): void {
            if ($value === self::MASK) {
                $count++;
            }
        });

        return $count;
    }

    /**
     * Tracy scrubber using these rules.
     *
     * @return Closure(int|string, mixed, ?string): bool
     */
    public function scrubber(): Closure
    {
        return fn (int|string $key, mixed $value = null, ?string $class = null): bool => $this->isSensitive((string) $key);
    }

    /**
     * Redact one array entry.
     *
     * @param string $key   Entry key
     * @param mixed  $value Entry value
     * @param int    $depth Current nesting level
     * @return mixed
     */
    private function redactEntry(string $key, mixed $value, int $depth): mixed
    {
        if ($this->isSensitive($key)) {
            return self::MASK;
        }

        if (is_array($value)) {
            return $depth + 1 < $this->maxDepth
                ? $this->redact($value, $depth + 1)
                : '[array ' . count($value) . ' items]';
        }

        return $this->value(null, $value);
    }

    /**
     * Strip quotes, prefix and separators.
     *
     * @param string $key Raw key, e.g. `users`.`password`
     * @return string
     */
    private function normalize(string $key): string
    {
        $key = str_replace(['`', '"', '[', ']'], '', $key);
        $parts = explode('.', $key);

        return str_replace('-', '_', strtolower(trim((string) end($parts))));
    }

    /**
     * Convert any value to a scalar.
     *
     * @param mixed $value Raw value
     * @return int|float|string|bool|null
     */
    private function toScalar(mixed $value): int|float|string|bool|null
    {
        return match (true) {
            $value === null || is_scalar($value) => $value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            is_resource($value) => '[resource]',
            is_array($value) => '[array ' . count($value) . ' items]',
            default => '[' . get_debug_type($value) . ']',
        };
    }

    /**
     * Shorten long or binary strings.
     *
     * @param string $value Raw string
     * @return string
     */
    private function truncate(string $value): string
    {
        if (mb_check_encoding($value, 'UTF-8') === false) {
            return '[binary ' . strlen($value) . ' bytes]';
        }

        if (mb_strlen($value) <= $this->maxLength) {
            return $value;
        }

        return mb_substr($value, 0, $this->maxLength) . '…';
    }
}
