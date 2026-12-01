<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Bar;

/**
 * Inserts the bar before the last </body>.
 */
final class BarInjector
{
    /**
     * Insert bar HTML with the anti-duplicate marker.
     *
     * @param string $body Full HTML document
     * @param string $bar  Rendered bar HTML
     * @return string
     */
    public function inject(string $body, string $bar): string
    {
        $position = strripos($body, '</body>');

        if ($position === false) {
            return $body;
        }

        return substr($body, 0, $position)
            . Eligibility::MARKER . "\n" . $bar . "\n"
            . substr($body, $position);
    }
}
