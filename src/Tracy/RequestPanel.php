<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tracy;

use Juksgraphic\FlightDebug\Http\RequestReader;
use Juksgraphic\FlightDebug\Redactor;
use Throwable;
use Tracy\IBarPanel;

/**
 * Tracy bar panel for the redacted request.
 */
final class RequestPanel implements IBarPanel
{
    /**
     * Build the panel.
     *
     * @param RequestReader    $reader   Redacted request sections
     * @param TemplateRenderer $renderer Template renderer
     */
    public function __construct(
        private readonly RequestReader $reader,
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
        try {
            $label = $this->reader->label();
        } catch (Throwable) {
            $label = 'Request';
        }

        return $this->renderer->render('request.tab.phtml', ['label' => $label]);
    }

    /**
     * Render the opened panel.
     *
     * @return string
     */
    public function getPanel(): string
    {
        try {
            $sections = $this->reader->sections($_SERVER);
            $error = null;
        } catch (Throwable $e) {
            $sections = [];
            $error = $e;
        }

        return $this->renderer->render('request.panel.phtml', [
            'sections' => $sections,
            'masked' => Redactor::countMasked($sections),
            'error' => $error,
        ]);
    }
}
