<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tracy;

use flight\Engine;
use Juksgraphic\FlightDebug\Redactor;
use Throwable;
use Tracy\IBarPanel;

/**
 * Tracy bar panel for redacted Flight variables.
 */
final class FlightVarsPanel implements IBarPanel
{
    /**
     * Build the panel.
     *
     * @param Engine           $app      Flight application
     * @param Redactor         $redactor Masks sensitive values
     * @param TemplateRenderer $renderer Template renderer
     */
    public function __construct(
        private readonly Engine $app,
        private readonly Redactor $redactor,
        private readonly TemplateRenderer $renderer,
    ) {
    }

    /**
     * Render the bar tab.
     *
     * @return string
     */
    public function getTab(): string
    {
        return $this->renderer->render('flight-vars.tab.phtml');
    }

    /**
     * Render the opened panel.
     *
     * @return string
     */
    public function getPanel(): string
    {
        try {
            $vars = (array) $this->app->get(null);
            ksort($vars, SORT_NATURAL);
            $vars = $this->redactor->redact($vars);
            $error = null;
        } catch (Throwable $e) {
            $vars = [];
            $error = $e;
        }

        return $this->renderer->render('flight-vars.panel.phtml', [
            'vars' => $vars,
            'masked' => Redactor::countMasked($vars),
            'error' => $error,
        ]);
    }
}
