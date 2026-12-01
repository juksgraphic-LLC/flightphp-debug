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
