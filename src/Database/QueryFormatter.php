<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Database;

use Illuminate\Database\Connection;
use Juksgraphic\FlightDebug\Redactor;
use Throwable;

/**
 * Builds readable, redacted SQL.
 */
final class QueryFormatter
{
    /**
     * Build the formatter.
     *
     * @param Connection        $connection Provides the SQL grammar
     * @param Redactor          $redactor   Masks sensitive values
     * @param PlaceholderMapper $mapper     Maps placeholders to columns
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Redactor $redactor,
        private readonly PlaceholderMapper $mapper,
    ) {
    }

    /**
     * Redacted bindings, in placeholder order.
     *
     * @param QueryRecord $record Query to process
     * @return list<int|float|string|bool|null>
     */
    public function safeBindings(QueryRecord $record): array
    {
        $columns = $this->mapper->columns($record->sql);
        $safe = [];

        foreach ($record->bindings as $index => $value) {
            $safe[] = $this->redactor->value($columns[$index] ?? null, $value);
        }

        return $safe;
    }

    /**
     * SQL with redacted values inlined.
     *
     * @param QueryRecord $record Query to format
     * @return string
     */
    public function format(QueryRecord $record): string
    {
        $bindings = $this->safeBindings($record);

        if ($bindings === []) {
            return $record->sql;
        }

        try {
            return $this->connection->getQueryGrammar()->substituteBindingsIntoRawSql($record->sql, $bindings);
        } catch (Throwable) {
            $json = json_encode($bindings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

            return $record->sql . ' /* bindings: ' . $json . ' */';
        }
    }
}
