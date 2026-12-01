<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tracy;

use Juksgraphic\FlightDebug\Http\ResponseReader;
use Juksgraphic\FlightDebug\Redactor;
use Throwable;
use Tracy\IBarPanel;

/**
 * Tracy bar panel for the redacted response.
 */
final class ResponsePanel implements IBarPanel
{
    /**
     * Build the panel.
     *
     * @param ResponseReader   $reader   Redacted response data
     * @param TemplateRenderer $renderer Template renderer
     */
    public function __construct(
        private readonly ResponseReader $reader,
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
            $status = $this->reader->status();
        } catch (Throwable) {
            $status = 0;
        }

        return $this->renderer->render('response.tab.phtml', [
            'status' => $status,
            'class' => ResponseReader::statusClass($status),
        ]);
    }

    /**
     * Render the opened panel.
     *
     * @return string
     */
    public function getPanel(): string
    {
        try {
            $status = $this->reader->status();
            $headers = $this->reader->headers();
            $body = $this->reader->body();
            $error = null;
        } catch (Throwable $e) {
            $status = 0;
            $headers = [];
            $body = null;
            $error = $e;
        }

        return $this->renderer->render('response.panel.phtml', [
            'status' => $status,
            'reason' => ResponseReader::reason($status),
            'class' => ResponseReader::statusClass($status),
            'headers' => $headers,
            'body' => $body,
            'masked' => Redactor::countMasked($headers),
            'limit' => ResponseReader::BODY_LIMIT,
            'error' => $error,
        ]);
    }
}
