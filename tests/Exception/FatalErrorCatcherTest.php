<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Exception;

use ErrorException;
use Juksgraphic\FlightDebug\Exception\FatalErrorCatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FatalErrorCatcherTest extends TestCase
{
    #[Test]
    public function convertsAFatalErrorToAnException(): void
    {
        $exception = FatalErrorCatcher::toException([
            'type' => E_ERROR,
            'message' => 'Allowed memory size exhausted',
            'file' => '/app/Controller.php',
            'line' => 42,
        ]);

        self::assertInstanceOf(ErrorException::class, $exception);
        self::assertSame(E_ERROR, $exception->getSeverity());
        self::assertSame('Allowed memory size exhausted', $exception->getMessage());
        self::assertSame('/app/Controller.php', $exception->getFile());
        self::assertSame(42, $exception->getLine());
    }

    #[Test]
    public function keepsAnXdebugTrace(): void
    {
        $trace = [['file' => '/app/a.php', 'line' => 3, 'function' => 'boom']];
        $exception = FatalErrorCatcher::toException(['type' => E_ERROR, 'message' => 'x', 'file' => '/f', 'line' => 1, 'trace' => $trace]);

        self::assertNotNull($exception);
        self::assertSame($trace, $exception->getTrace());
    }

    /**
     * Error types left to their usual handlers.
     *
     * @return array<string, array{array<string, mixed>|null}>
     */
    public static function nonFatal(): array
    {
        return [
            'no error' => [null],
            'warning' => [['type' => E_WARNING, 'message' => 'w', 'file' => '/f', 'line' => 1]],
            'deprecation' => [['type' => E_DEPRECATED, 'message' => 'd', 'file' => '/f', 'line' => 1]],
            'compile warning' => [['type' => E_COMPILE_WARNING, 'message' => 'c', 'file' => '/f', 'line' => 1]],
        ];
    }

    /**
     * @param array<string, mixed>|null $error error_get_last() result
     */
    #[Test]
    #[DataProvider('nonFatal')]
    public function ignoresNonFatalErrors(?array $error): void
    {
        self::assertNull(FatalErrorCatcher::toException($error));
    }

    #[Test]
    public function doesNothingWithoutAScreen(): void
    {
        FatalErrorCatcher::attach(null);
        @trigger_error('not fatal', E_USER_NOTICE);

        FatalErrorCatcher::onShutdown();

        self::assertSame('not fatal', error_get_last()['message'] ?? null);
    }
}
