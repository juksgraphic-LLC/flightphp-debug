<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Exception;

use Throwable;
use Tracy\Debugger;
use Tracy\Helpers;
use Tracy\ILogger;

/**
 * Shows the kit exception page in the browser.
 *
 * Registered as the uncaught exception handler, after Tracy.
 * htmx requests get the page too, flagged by a header:
 * the bar shows it in an overlay. Other non-HTML contexts
 * (CLI, plain AJAX) and any failure fall back to Tracy.
 */
final class ExceptionScreen
{
    /** Response header marking the kit exception page. */
    public const string HEADER = 'X-JG-Exception';

    /**
     * Build the screen handler.
     *
     * @param ExceptionPage   $page Kit exception page
     * @param RequestScrubber $urls Masks URL secrets for Tracy
     */
    public function __construct(
        private readonly ExceptionPage $page,
        private readonly RequestScrubber $urls,
    ) {
    }

    /**
     * Install as uncaught exception handler.
     *
     * @return void
     */
    public function install(): void
    {
        set_exception_handler(function (Throwable $exception): void {
            $this->handle($exception);
            exit(255);
        });
    }

    /**
     * Log, then render or delegate to Tracy.
     *
     * @param Throwable $exception Uncaught exception
     * @return void
     */
    public function handle(Throwable $exception): void
    {
        if (! $this->canRender()) {
            $this->tracyFallback($exception);

            return;
        }

        try {
            Helpers::improveException($exception);
            $logFile = $this->log($exception);
            $html = $this->page->renderScreen($exception, $logFile, $this->tracyHtml($exception, $logFile));

            Debugger::removeOutputBuffers(errorOccurred: true);
            if (! headers_sent()) {
                http_response_code(500);
                header('Content-Type: text/html; charset=UTF-8');
                header(self::HEADER . ': 1');
            }
            echo $html;
        } catch (Throwable) {
            $this->tracyFallback($exception);
        }
    }

    /**
     * Tracy's handler, URL secrets masked.
     *
     * @param Throwable $exception Uncaught exception
     * @return void
     */
    private function tracyFallback(Throwable $exception): void
    {
        $this->urls->run(static function () use ($exception): void {
            Debugger::exceptionHandler($exception);
        });
    }

    /**
     * HTML page or htmx request.
     *
     * htmx requests bypass Helpers::isHtmlMode(): Tracy's bar
     * adds X-Tracy-Ajax to them, which would show its BlueScreen.
     *
     * @return bool
     */
    private function canRender(): bool
    {
        $htmx = ($_SERVER['HTTP_HX_REQUEST'] ?? '') === 'true';

        return PHP_SAPI !== 'cli' && ($htmx || Helpers::isHtmlMode());
    }

    /**
     * Log through Tracy (our logger).
     *
     * @param Throwable $exception Exception to log
     * @return string|null Log file path
     */
    private function log(Throwable $exception): ?string
    {
        try {
            $file = Debugger::log($exception, ILogger::EXCEPTION);
        } catch (Throwable) {
            return null;
        }

        return is_string($file) ? $file : null;
    }

    /**
     * Tracy BlueScreen HTML for the embedded view.
     *
     * @param Throwable   $exception Exception to render
     * @param string|null $logFile   Our log file, if written
     * @return string|null
     */
    private function tracyHtml(Throwable $exception, ?string $logFile): ?string
    {
        $tracyFile = $logFile !== null ? ExceptionLogger::tracyFileFor($logFile) : null;
        if ($tracyFile !== null && is_file($tracyFile)) {
            return (string) file_get_contents($tracyFile);
        }

        ob_start();

        try {
            $this->urls->run(static function () use ($exception): void {
                Debugger::getBlueScreen()->render($exception);
            });
        } catch (Throwable) {
            // Tracy view optional
        }

        return (string) ob_get_clean() ?: null;
    }
}
