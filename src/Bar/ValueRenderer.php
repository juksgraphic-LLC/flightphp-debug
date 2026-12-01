<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Bar;

use Juksgraphic\FlightDebug\Redactor;

/**
 * Renders redacted values as escaped HTML.
 *
 * Arrays become native <details> trees, no JavaScript needed.
 */
final class ValueRenderer
{
    /** Arrays up to this size open by default. */
    private const int OPEN_LIMIT = 8;

    /**
     * Render one value.
     *
     * @param mixed $value Already redacted value
     * @param int   $depth Current nesting level
     * @return string
     */
    public function render(mixed $value, int $depth = 0): string
    {
        return match (true) {
            $value === null => '<span class="jg-v-null">null</span>',
            is_bool($value) => '<span class="jg-v-bool">' . ($value ? 'true' : 'false') . '</span>',
            is_int($value), is_float($value) => '<span class="jg-v-num">' . $this->escape((string) $value) . '</span>',
            $value === Redactor::MASK => '<span class="jg-v-mask" title="Masked: sensitive key">' . Redactor::MASK . '</span>',
            is_string($value) => '<span class="jg-v-str">' . $this->escape($value) . '</span>',
            is_array($value) => $this->renderArray($value, $depth),
            default => $this->escape(get_debug_type($value)),
        };
    }

    /**
     * Render an array as a tree.
     *
     * @param array<array-key, mixed> $items Array to render
     * @param int                     $depth Current nesting level
     * @return string
     */
    private function renderArray(array $items, int $depth): string
    {
        if ($items === []) {
            return '<span class="jg-v-empty">[]</span>';
        }

        $open = $depth === 0 && count($items) <= self::OPEN_LIMIT ? ' open' : '';
        $rows = '';

        foreach ($items as $key => $value) {
            $rows .= '<div class="jg-v-row"><span class="jg-v-key">' . $this->escape((string) $key) . '</span>'
                . $this->render($value, $depth + 1) . '</div>';
        }

        return '<details class="jg-v-tree"' . $open . '><summary>array (' . count($items) . ')</summary>' . $rows . '</details>';
    }

    /**
     * Escape text for HTML.
     *
     * @param string $text Raw text
     * @return string
     */
    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
