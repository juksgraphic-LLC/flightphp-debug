<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Exception;

use ErrorException;
use ReflectionProperty;
use Throwable;

/**
 * Shows fatal errors on the kit page.
 *
 * Fatal errors skip exception handlers: Tracy renders them
 * from its shutdown function. This one must be registered
 * before Debugger::enable() so it runs first, then clears
 * the error so Tracy does not render it again.
 */
final class FatalErrorCatcher
{
    /** Error types PHP cannot recover from. */
    private const array FATAL = [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE, E_RECOVERABLE_ERROR, E_USER_ERROR];

    /** Headroom for rendering after memory exhaustion. */
    private const int MEMORY_HEADROOM = 64 * 1024 * 1024;

    private static bool $registered = false;

    private static ?ExceptionScreen $screen = null;

    /**
     * Register the shutdown function once.
     *
     * Call before Debugger::enable(): order matters.
     *
     * @return void
     */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        self::$registered = true;
        register_shutdown_function(self::onShutdown(...));
    }

    /**
     * Screen that renders fatal errors.
     *
     * @param ExceptionScreen|null $screen Null detaches
     * @return void
     */
    public static function attach(?ExceptionScreen $screen): void
    {
        self::$screen = $screen;
    }

    /**
     * Render the last fatal error.
     *
     * @return void
     */
    public static function onShutdown(): void
    {
        $exception = self::toException(error_get_last());
        if (self::$screen === null || $exception === null) {
            return;
        }

        self::makeRoom($exception);

        try {
            self::$screen->handle($exception);
        } catch (Throwable) {
            // Leave the error to Tracy
            return;
        }

        error_clear_last();
    }

    /**
     * Fatal error as an exception.
     *
     * @param array<string, mixed>|null $error Result of error_get_last()
     * @return ErrorException|null Null when not fatal
     */
    public static function toException(?array $error): ?ErrorException
    {
        $type = $error['type'] ?? null;
        if (! in_array($type, self::FATAL, true)) {
            return null;
        }

        $exception = new ErrorException(
            (string) ($error['message'] ?? ''),
            0,
            (int) $type,
            (string) ($error['file'] ?? ''),
            (int) ($error['line'] ?? 0),
        );

        // Xdebug adds the real trace, as Tracy uses it
        if (isset($error['trace']) && is_array($error['trace']) && $error['trace'] !== []) {
            (new ReflectionProperty(\Exception::class, 'trace'))->setValue($exception, $error['trace']);
        }

        return $exception;
    }

    /**
     * Memory and time to render.
     *
     * @param ErrorException $exception Fatal error
     * @return void
     */
    private static function makeRoom(ErrorException $exception): void
    {
        if (str_starts_with($exception->getMessage(), 'Allowed memory size')) {
            @ini_set('memory_limit', (string) (memory_get_usage(true) + self::MEMORY_HEADROOM));
        }

        @set_time_limit(30);
    }
}
