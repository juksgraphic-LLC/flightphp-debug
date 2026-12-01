<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tracy;

use Juksgraphic\FlightDebug\Database\QueryAnalyzer;
use Juksgraphic\FlightDebug\Database\QueryFormatter;
use Juksgraphic\FlightDebug\Database\QueryLogReader;
use Juksgraphic\FlightDebug\Database\QueryReport;
use Juksgraphic\FlightDebug\Database\SqlHighlighter;
use Throwable;
use Tracy\IBarPanel;

/**
 * Tracy bar panel for Eloquent queries.
 */
final class DatabasePanel implements IBarPanel
{
    private ?QueryReport $report = null;

    private ?Throwable $error = null;

    /**
     * Build the panel.
     *
     * @param QueryLogReader   $reader    Query source
     * @param QueryAnalyzer    $analyzer  Totals and warnings
     * @param QueryFormatter   $formatter   Redacted SQL output
     * @param SqlHighlighter   $highlighter SQL to highlighted HTML
     * @param TemplateRenderer $renderer    Template renderer
     */
    public function __construct(
        private readonly QueryLogReader $reader,
        private readonly QueryAnalyzer $analyzer,
        private readonly QueryFormatter $formatter,
        private readonly SqlHighlighter $highlighter,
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
        return $this->renderer->render('database.tab.phtml', $this->vars());
    }

    /**
     * Render the opened panel.
     *
     * @return string
     */
    public function getPanel(): string
    {
        return $this->renderer->render('database.panel.phtml', $this->vars());
    }

    /**
     * Template variables, analyzed once.
     *
     * @return array<string, mixed>
     */
    private function vars(): array
    {
        if ($this->report === null && $this->error === null) {
            try {
                $this->report = $this->analyzer->analyze($this->reader->records());
            } catch (Throwable $e) {
                $this->error = $e;
            }
        }

        return [
            'report' => $this->report,
            'error' => $this->error,
            'formatter' => $this->formatter,
            'highlighter' => $this->highlighter,
        ];
    }
}
