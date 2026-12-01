<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Database;

use Juksgraphic\FlightDebug\Redactor;

/**
 * Turns SQL into escaped, highlighted HTML.
 *
 * Literals and quoted identifiers are never highlighted inside.
 */
final class SqlHighlighter
{
    private const array KEYWORDS = [
        'select', 'from', 'where', 'and', 'or', 'not', 'null', 'is', 'in', 'like', 'between', 'exists',
        'insert', 'into', 'values', 'update', 'set', 'delete', 'replace', 'ignore', 'returning',
        'join', 'left', 'right', 'inner', 'outer', 'cross', 'on', 'as', 'using',
        'order', 'group', 'by', 'having', 'limit', 'offset', 'union', 'all', 'distinct',
        'case', 'when', 'then', 'else', 'end', 'asc', 'desc',
        'count', 'sum', 'avg', 'min', 'max', 'coalesce',
        'create', 'alter', 'drop', 'table', 'index', 'if', 'default',
    ];

    /** Literals, backtick and double-quoted identifiers. */
    private const string QUOTED = "/('(?:[^'\\\\]|\\\\.|'')*'|`(?:[^`]|``)*`|\"(?:[^\"]|\"\")*\")/s";

    /**
     * Highlight SQL as safe HTML.
     *
     * @param string $sql Plain SQL, possibly with inlined values
     * @return string
     */
    public function highlight(string $sql): string
    {
        $parts = preg_split(self::QUOTED, $sql, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $html = '';

        foreach ($parts === false ? [$sql] : $parts as $part) {
            $html .= match ($part[0]) {
                "'" => $this->literal($part),
                '`', '"' => $this->escape($part),
                default => $this->code($part),
            };
        }

        return $html;
    }

    /**
     * Wrap a string literal.
     *
     * @param string $literal Quoted literal, quotes included
     * @return string
     */
    private function literal(string $literal): string
    {
        $class = $literal === "'" . Redactor::MASK . "'" ? 'jg-sql-mask' : 'jg-sql-str';

        return '<span class="' . $class . '">' . $this->escape($literal) . '</span>';
    }

    /**
     * Highlight keywords and numbers.
     *
     * @param string $code SQL outside quotes
     * @return string
     */
    private function code(string $code): string
    {
        $html = $this->escape($code);
        $html = (string) preg_replace('/\b(' . implode('|', self::KEYWORDS) . ')\b/i', '<span class="jg-sql-kw">$1</span>', $html);

        return (string) preg_replace('/(?<![\w.#&;-])(\d+(?:\.\d+)?)(?![\w])/', '<span class="jg-sql-num">$1</span>', $html);
    }

    /**
     * Escape for HTML without numeric entities.
     *
     * @param string $text Raw text
     * @return string
     */
    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
