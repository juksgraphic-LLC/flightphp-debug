<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Exception;

use Throwable;
use Tracy\BlueScreen;
use Tracy\Logger;

/**
 * Tracy logger writing the kit exception page.
 *
 * exception--…--{hash}.html        our page (name kept: exception.log links to it)
 * exception--…--{hash}--tracy.html Tracy's full BlueScreen (+ .md)
 *
 * Tracy deduplicates on files ending with "{hash}.html",
 * which the "--tracy.html" sibling never matches.
 */
final class ExceptionLogger extends Logger
{
    /**
     * Build the logger.
     *
     * @param string|null       $directory  Log directory
     * @param string|list<string>|null $email Error notification email
     * @param BlueScreen|null   $blueScreen Tracy BlueScreen (with scrubber)
     * @param ExceptionPage     $page       Kit exception page
     * @param RequestScrubber|null $urls    Masks URL secrets while writing
     */
    public function __construct(
        ?string $directory,
        string|array|null $email,
        ?BlueScreen $blueScreen,
        private readonly ExceptionPage $page,
        private readonly ?RequestScrubber $urls = null,
    ) {
        parent::__construct($directory, $email, $blueScreen);
    }

    /**
     * Log with URL secrets masked.
     *
     * Covers the .log line, Tracy's file and ours.
     *
     * @param mixed  $message Message or Throwable
     * @param string $level   Tracy log level
     * @return string|null Exception file, if any
     */
    public function log(mixed $message, string $level = self::INFO)
    {
        return $this->urls !== null
            ? $this->urls->run(fn () => parent::log($message, $level))
            : parent::log($message, $level);
    }

    /**
     * Sibling Tracy file for a log file.
     *
     * @param string $file Our exception file path
     * @return string
     */
    public static function tracyFileFor(string $file): string
    {
        return preg_replace('/\.html$/', '', $file) . '--tracy.html';
    }

    /**
     * Write Tracy's file, then ours.
     *
     * Falls back to a copy of Tracy's page if ours fails:
     * an exception is never left unlogged.
     *
     * @param Throwable   $exception Exception to log
     * @param string|null $file      Target file path
     * @return string Logged file path
     */
    protected function logException(Throwable $exception, ?string $file = null): string
    {
        $file ??= $this->getExceptionFile($exception);
        $tracyFile = self::tracyFileFor($file);

        parent::logException($exception, $tracyFile);

        if (is_file($file)) {
            return $file;
        }

        try {
            $html = $this->page->renderFile($exception, basename($tracyFile));
            if (@file_put_contents($file, $html, LOCK_EX) === false) {
                @copy($tracyFile, $file);
            }
        } catch (Throwable) {
            @copy($tracyFile, $file);
        }

        return $file;
    }
}
