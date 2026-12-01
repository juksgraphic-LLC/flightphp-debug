<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests;

use flight\Engine;
use Juksgraphic\FlightDebug\DebugConfig;
use Juksgraphic\FlightDebug\DebugServiceProvider;
use Juksgraphic\FlightDebug\Exception\ExceptionLogger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tracy\Debugger;

final class ProtectLogsTest extends TestCase
{
    #[Test]
    public function productionModeShowsTheCustomErrorPage(): void
    {
        [$output, $status, $log] = $this->handle(new DebugConfig(
            errorPage: static fn (\Throwable $e): string => '<h1>Custom 500</h1>',
        ));

        self::assertSame(500, $status);
        self::assertSame('<h1>Custom 500</h1>', $output);
        self::assertStringContainsString('Production failure', $log, 'Still logged');
    }

    #[Test]
    public function aFailingErrorPageFallsBackToFlight(): void
    {
        [$output, $status, $log] = $this->handle(new DebugConfig(
            errorPage: static function (\Throwable $e): string {
                echo 'partial output';

                throw new \LogicException('Broken error page');
            },
        ));

        self::assertSame(500, $status);
        self::assertStringContainsString('500 Internal Server Error', $output);
        self::assertStringNotContainsString('partial output', $output);
        self::assertStringContainsString('Broken error page', $log, 'Page failure logged');
    }

    /**
     * Run Flight's error method in production mode.
     *
     * @param DebugConfig $config Package options
     * @return array{string, int, string} Output, status, exception.log
     */
    private function handle(DebugConfig $config): array
    {
        $dir = sys_get_temp_dir() . '/jg-prod-' . bin2hex(random_bytes(6));
        mkdir($dir);
        $previousLogger = Debugger::getLogger();
        $previousDir = Debugger::$logDirectory;
        Debugger::$logDirectory = $dir;
        $app = new Engine();

        try {
            (new DebugServiceProvider($config))->protectLogs($app);

            ob_start();
            $app->error(new RuntimeException('Production failure'));
            $output = (string) ob_get_clean();

            return [$output, $app->response()->status(), (string) file_get_contents($dir . '/exception.log')];
        } finally {
            Debugger::setLogger($previousLogger);
            Debugger::$logDirectory = $previousDir;
            foreach (glob($dir . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }

    #[Test]
    public function productionModeLogsFlightErrorsWithKitPage(): void
    {
        $dir = sys_get_temp_dir() . '/jg-prod-' . bin2hex(random_bytes(6));
        mkdir($dir);
        $previousLogger = Debugger::getLogger();
        $previousDir = Debugger::$logDirectory;
        Debugger::$logDirectory = $dir;
        $app = new Engine();

        try {
            (new DebugServiceProvider(new DebugConfig()))->protectLogs($app);
            self::assertInstanceOf(ExceptionLogger::class, Debugger::getLogger());

            ob_start();
            $app->error(new RuntimeException('Production failure'));
            $output = (string) ob_get_clean();

            self::assertSame(500, $app->response()->status());
            self::assertStringContainsString('500 Internal Server Error', $output, 'Flight default response kept');
            self::assertStringNotContainsString('Production failure', $output, 'No details leak to visitors');
            self::assertStringContainsString('Production failure', (string) file_get_contents($dir . '/exception.log'));
            self::assertCount(1, glob($dir . '/exception--*[0-9a-f].html') ?: []);
        } finally {
            Debugger::setLogger($previousLogger);
            Debugger::$logDirectory = $previousDir;
            foreach (glob($dir . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }
}
