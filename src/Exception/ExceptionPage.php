<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Exception;

use Juksgraphic\FlightDebug\Tracy\TemplateRenderer;
use Throwable;

/**
 * Renders the standalone exception page.
 *
 * Self-contained HTML (inline CSS/JS): log files are
 * opened on their own, without the app or a CDN.
 */
final class ExceptionPage
{
    public const string MODE_FILE = 'file';
    public const string MODE_SCREEN = 'screen';

    private const string CSS_FILE = __DIR__ . '/../../assets/exception.css';
    private const string JS_FILE = __DIR__ . '/../../assets/exception.js';

    /**
     * Build the page renderer.
     *
     * @param ExceptionPresenter $presenter Exception data
     * @param TemplateRenderer   $renderer  Template renderer
     */
    public function __construct(
        private readonly ExceptionPresenter $presenter,
        private readonly TemplateRenderer $renderer,
    ) {
    }

    /**
     * Page written to the log directory.
     *
     * @param Throwable $exception     Logged exception
     * @param string    $tracyFileName Sibling Tracy BlueScreen file name
     * @return string
     */
    public function renderFile(Throwable $exception, string $tracyFileName): string
    {
        return $this->render($exception, self::MODE_FILE, [
            'tracyHref' => rawurlencode($tracyFileName),
            'tracyHtml' => null,
            'logFile' => null,
        ]);
    }

    /**
     * Page shown in the browser.
     *
     * @param Throwable   $exception Uncaught exception
     * @param string|null $logFile   Written log file, if any
     * @param string|null $tracyHtml Tracy BlueScreen HTML, if any
     * @return string
     */
    public function renderScreen(Throwable $exception, ?string $logFile, ?string $tracyHtml): string
    {
        return $this->render($exception, self::MODE_SCREEN, [
            'tracyHref' => null,
            'tracyHtml' => $tracyHtml,
            'logFile' => $logFile,
        ]);
    }

    /**
     * Render the template.
     *
     * @param Throwable            $exception Exception to show
     * @param string               $mode      MODE_FILE or MODE_SCREEN
     * @param array<string, mixed> $vars      Mode-specific variables
     * @return string
     */
    private function render(Throwable $exception, string $mode, array $vars): string
    {
        return $this->renderer->render('exception.phtml', [
            ...$vars,
            'data' => $this->presenter->present($exception),
            'mode' => $mode,
            'css' => (string) file_get_contents(self::CSS_FILE),
            'js' => (string) file_get_contents(self::JS_FILE),
        ]);
    }
}
