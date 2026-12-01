<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Database;

/**
 * Guesses the column behind each "?" placeholder.
 *
 * Handles comparisons, LIKE, IN, BETWEEN, UPDATE SET
 * and INSERT column lists. Unknown placeholders map to null.
 */
final class PlaceholderMapper
{
    private const string IDENTIFIER = '([`"\[\]\w.]+)';

    /** Prefix length inspected before a placeholder. */
    private const int LOOKBEHIND = 200;

    /**
     * Column name for each placeholder.
     *
     * @param string $sql SQL with "?" placeholders
     * @return list<string|null>
     */
    public function columns(string $sql): array
    {
        $insertColumns = $this->insertColumns($sql);
        $insertIndex = 0;
        $columns = [];

        foreach ($this->placeholderOffsets($sql) as $offset) {
            $start = max(0, $offset - self::LOOKBEHIND);
            $column = $this->columnBefore(substr($sql, $start, $offset - $start));

            if ($column === null && $insertColumns !== []) {
                $column = $insertColumns[$insertIndex % count($insertColumns)];
                $insertIndex++;
            }

            $columns[] = $column;
        }

        return $columns;
    }

    /**
     * Offsets of real placeholders.
     *
     * Skips string literals and escaped characters.
     *
     * @param string $sql SQL to scan
     * @return list<int>
     */
    private function placeholderOffsets(string $sql): array
    {
        $offsets = [];
        $inString = false;
        $length = strlen($sql);

        for ($i = 0; $i < $length; $i++) {
            $pair = $sql[$i] . ($sql[$i + 1] ?? '');

            if (in_array($pair, ["\\'", "''", '??'], true)) {
                $i++;
            } elseif ($sql[$i] === "'") {
                $inString = !$inString;
            } elseif ($sql[$i] === '?' && $inString === false) {
                $offsets[] = $i;
            }
        }

        return $offsets;
    }

    /**
     * Column compared right before a placeholder.
     *
     * @param string $prefix SQL text preceding the placeholder
     * @return string|null
     */
    private function columnBefore(string $prefix): ?string
    {
        $id = self::IDENTIFIER;
        $patterns = [
            "/{$id}\s*(?:<=>|<>|!=|<=|>=|=|<|>)\s*$/i",
            "/{$id}\s+(?:not\s+)?i?like\s*$/i",
            "/{$id}\s+(?:not\s+)?in\s*\(\s*(?:\?\s*,\s*)*$/i",
            "/{$id}\s+(?:not\s+)?between\s*$/i",
            "/{$id}\s+(?:not\s+)?between\s+\?\s+and\s*$/i",
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $prefix, $match) === 1) {
                return $match[1];
            }
        }

        return null;
    }

    /**
     * Column list of an INSERT statement.
     *
     * @param string $sql SQL to inspect
     * @return list<string>
     */
    private function insertColumns(string $sql): array
    {
        $pattern = '/^\s*(?:insert|replace)\s+(?:ignore\s+)?into\s+\S+\s*\(([^)]*)\)\s*values/i';

        if (preg_match($pattern, $sql, $match) !== 1) {
            return [];
        }

        return array_values(array_map('trim', explode(',', $match[1])));
    }
}
