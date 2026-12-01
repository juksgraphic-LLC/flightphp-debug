<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Exception;

use flight\Engine;
use Illuminate\Database\Capsule\Manager as Capsule;
use Juksgraphic\FlightDebug\DebugConfig;
use Juksgraphic\FlightDebug\DebugServiceProvider;
use Juksgraphic\FlightDebug\Exception\ExceptionLogger;
use Juksgraphic\FlightDebug\Exception\ExceptionPage;
use Juksgraphic\FlightDebug\Exception\ExceptionPresenter;
use Juksgraphic\FlightDebug\Exception\RequestScrubber;
use Juksgraphic\FlightDebug\Http\RequestReader;
use Juksgraphic\FlightDebug\Http\ServerFilter;
use Juksgraphic\FlightDebug\Redactor;
use Juksgraphic\FlightDebug\Tracy\TemplateRenderer;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tracy\BlueScreen;
use Tracy\Debugger;
use Tracy\ILogger;

final class ExceptionLoggerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/jg-exception-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    #[Test]
    public function writesKitPageAndKeepsTracyFile(): void
    {
        $file = $this->logger()->log($this->exception(), ILogger::EXCEPTION);

        self::assertIsString($file);
        self::assertFileExists($file);
        self::assertFileExists(ExceptionLogger::tracyFileFor($file));
        self::assertMatchesRegularExpression('#/exception--[\d-]+--[0-9a-f]{10}\.html$#', $file);

        $html = (string) file_get_contents($file);
        self::assertStringContainsString('Unhandled exception', $html);
        self::assertStringContainsString('RuntimeException', $html);
        self::assertStringContainsString('Caused by', $html);
        self::assertStringContainsString('href="' . rawurlencode(basename(ExceptionLogger::tracyFileFor($file))) . '"', $html);

        $log = (string) file_get_contents($this->directory . '/exception.log');
        self::assertStringContainsString('@@  ' . basename($file), $log);
    }

    #[Test]
    public function deduplicatesTheSameException(): void
    {
        $exception = $this->exception();
        $logger = $this->logger();

        $first = $logger->log($exception, ILogger::EXCEPTION);
        $second = $logger->log($exception, ILogger::EXCEPTION);

        self::assertSame($first, $second);
        self::assertCount(1, glob($this->directory . '/exception--*--tracy.html') ?: []);
    }

    #[Test]
    public function escapesMessagesAndMasksRequestSecrets(): void
    {
        // Built at runtime: the page shows the source excerpt around the throw line
        $urlSecret = strrev('terces-lru');
        $cliSecret = strrev('terces-ilc');
        $server = $_SERVER;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/reset?token=' . $urlSecret;
        $_SERVER['argv'] = ['runway', 'user:create', '--password=' . $cliSecret];

        try {
            $file = $this->logger()->log(new RuntimeException('<script>alert(1)</script>'), ILogger::EXCEPTION);
        } finally {
            $_SERVER = $server;
        }

        $html = (string) file_get_contents((string) $file);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringNotContainsString($urlSecret, $html);
        self::assertStringNotContainsString($cliSecret, $html);
        self::assertStringContainsString('--password=' . Redactor::MASK, $html);
    }

    #[Test]
    public function masksUrlSecretsInTracyFileAndRestoresServer(): void
    {
        $secret = strrev('terces-yrcat');
        $server = $_SERVER;
        $_SERVER['REQUEST_URI'] = '/reset?token=' . $secret;
        $_SERVER['QUERY_STRING'] = 'token=' . $secret;

        try {
            $file = (string) $this->logger()->log(new RuntimeException('boom'), ILogger::EXCEPTION);
            $restored = $_SERVER['REQUEST_URI'];
        } finally {
            $_SERVER = $server;
        }

        self::assertStringNotContainsString($secret, (string) file_get_contents(ExceptionLogger::tracyFileFor($file)));
        self::assertStringNotContainsString($secret, (string) file_get_contents($this->directory . '/exception.log'));
        self::assertSame('/reset?token=' . $secret, $restored, '$_SERVER must be restored after logging');
    }

    #[Test]
    public function providerInstallsLoggerAndHandler(): void
    {
        $previous = Debugger::getLogger();
        $capsule = new Capsule();
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $app = new Engine();

        try {
            (new DebugServiceProvider(new DebugConfig(databasePanelId: 'jg-exc-db', requestPanelId: 'jg-exc-req', flightPanelId: 'jg-exc-fl')))
                ->register($app, $capsule->getConnection());

            self::assertInstanceOf(ExceptionLogger::class, Debugger::getLogger());
            self::assertFalse($app->get('flight.handle_errors'));
        } finally {
            restore_exception_handler();
            Debugger::setLogger($previous);
        }
    }

    /**
     * Exception with a previous one.
     *
     * @return RuntimeException
     */
    private function exception(): RuntimeException
    {
        return new RuntimeException('Outer failure', 42, new LogicException('Inner cause'));
    }

    /**
     * Logger writing to the temp directory.
     *
     * @return ExceptionLogger
     */
    private function logger(): ExceptionLogger
    {
        $redactor = new Redactor((new DebugConfig())->sensitiveKeys());
        $app = new Engine();
        $reader = new RequestReader($app, $redactor, new ServerFilter([]));
        $presenter = new ExceptionPresenter($redactor, $reader, $app, dirname(__DIR__, 2));

        return new ExceptionLogger(
            $this->directory,
            null,
            new BlueScreen(),
            new ExceptionPage($presenter, new TemplateRenderer()),
            new RequestScrubber($reader),
        );
    }
}
