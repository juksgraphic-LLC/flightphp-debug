<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tracy;

use Closure;
use Tracy\Dumper;

/**
 * Renders package templates to HTML.
 *
 * Templates receive $e (escape) and $dump (Tracy dumper).
 */
final class TemplateRenderer
{
    private const string DIRECTORY = __DIR__ . '/../../templates';

    /**
     * Render a template with variables.
     *
     * @param string               $template File name in templates/
     * @param array<string, mixed> $vars     Variables exposed to template
     * @return string
     */
    public function render(string $template, array $vars = []): string
    {
        $vars['e'] = $this->escaper();
        $vars['dump'] = $this->dumper();

        return (static function (string $__file, array $__vars): string {
            extract($__vars, EXTR_SKIP);
            ob_start();

            try {
                require $__file;
            } finally {
                $html = (string) ob_get_clean();
            }

            return $html;
        })(self::DIRECTORY . '/' . $template, $vars);
    }

    /**
     * HTML escaping closure.
     *
     * @return Closure(mixed): string
     */
    private function escaper(): Closure
    {
        return static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Tracy dump closure for redacted data.
     *
     * @return Closure(mixed): string
     */
    private function dumper(): Closure
    {
        return static fn (mixed $value): string => Dumper::toHtml($value, [
            Dumper::DEPTH => 5,
            Dumper::TRUNCATE => 200,
            Dumper::COLLAPSE_COUNT => 10,
            Dumper::LOCATION => false,
        ]);
    }
}
