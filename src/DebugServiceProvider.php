<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug;

use Closure;
use flight\Engine;
use Illuminate\Database\Connection;
use Juksgraphic\FlightDebug\Bar\BarInjector;
use Juksgraphic\FlightDebug\Bar\DebugBar;
use Juksgraphic\FlightDebug\Bar\Eligibility;
use Juksgraphic\FlightDebug\Bar\IssueCollector;
use Juksgraphic\FlightDebug\Bar\SnapshotBuilder;
use Juksgraphic\FlightDebug\Bar\ValueRenderer;
use Juksgraphic\FlightDebug\Database\PlaceholderMapper;
use Juksgraphic\FlightDebug\Database\QueryAnalyzer;
use Juksgraphic\FlightDebug\Database\QueryFormatter;
use Juksgraphic\FlightDebug\Database\QueryLogReader;
use Juksgraphic\FlightDebug\Database\SqlHighlighter;
use Juksgraphic\FlightDebug\Exception\ExceptionLogger;
use Juksgraphic\FlightDebug\Exception\ExceptionPage;
use Juksgraphic\FlightDebug\Exception\ExceptionPresenter;
use Juksgraphic\FlightDebug\Exception\ExceptionScreen;
use Juksgraphic\FlightDebug\Exception\FatalErrorCatcher;
use Juksgraphic\FlightDebug\Exception\RequestScrubber;
use Juksgraphic\FlightDebug\Http\RequestReader;
use Juksgraphic\FlightDebug\Http\ResponseReader;
use Juksgraphic\FlightDebug\Http\ServerFilter;
use Juksgraphic\FlightDebug\Tracy\AssetCacheBuster;
use Juksgraphic\FlightDebug\Tracy\DatabasePanel;
use Juksgraphic\FlightDebug\Tracy\FlightVarsPanel;
use Juksgraphic\FlightDebug\Tracy\RequestPanel;
use Juksgraphic\FlightDebug\Tracy\ResponsePanel;
use Juksgraphic\FlightDebug\Tracy\TemplateRenderer;
use Throwable;
use Tracy\Debugger;
use Tracy\ILogger;

/**
 * Package entry point, wires everything.
 */
final class DebugServiceProvider
{
    /** Kit-styled CSS appended to Tracy's assets. */
    public const string THEME_FILE = __DIR__ . '/../assets/tracy-theme.css';

    /** Keeps the bar alive across htmx swaps. */
    public const string HTMX_FILE = __DIR__ . '/../assets/tracy-htmx.js';

    /**
     * Build the provider.
     *
     * @param DebugConfig $config Package options
     */
    public function __construct(private readonly DebugConfig $config = new DebugConfig())
    {
    }

    /**
     * Prepare Tracy before it is enabled.
     *
     * Hides Tracy's bar unless the bar's
     * "Tracy bar" preference cookie is on.
     * Fatal errors and asset versioning need
     * shutdown functions registered before Tracy's.
     *
     * @return void
     */
    public static function beforeEnable(): void
    {
        FatalErrorCatcher::register();
        AssetCacheBuster::register();
        self::registerAssets();
        Debugger::$showBar = ($_COOKIE[DebugConfig::NATIVE_BAR_COOKIE] ?? '') === '1';
    }

    /**
     * Register panels, hooks and the bar.
     *
     * Call only in development, after Debugger::enable().
     * Same panel ids replace tracy-extensions' unsafe panels.
     *
     * @param Engine     $app        Flight application
     * @param Connection $connection Eloquent connection to inspect
     * @return void
     */
    public function register(Engine $app, Connection $connection): void
    {
        $keys = $this->config->sensitiveKeys();
        $redactor = new Redactor($keys, $this->config->maxValueLength);
        $renderer = new TemplateRenderer();
        $requestReader = new RequestReader($app, $redactor, ServerFilter::fromEnvironment());

        $queries = new QueryLogReader($connection);
        $queries->enable();
        $analyzer = new QueryAnalyzer($this->config->slowQueryMs);
        $formatter = new QueryFormatter($connection, $redactor, new PlaceholderMapper());
        $highlighter = new SqlHighlighter();

        $bar = Debugger::getBar();
        $bar->addPanel(new DatabasePanel($queries, $analyzer, $formatter, $highlighter, $renderer), $this->config->databasePanelId);
        $bar->addPanel(new RequestPanel($requestReader, $renderer), $this->config->requestPanelId);
        $bar->addPanel(new FlightVarsPanel($app, $redactor, $renderer), $this->config->flightPanelId);
        $bar->addPanel(new ResponsePanel(new ResponseReader($app, $redactor), $renderer), $this->config->responsePanelId);

        $debugBar = $this->config->injectBar
            ? new DebugBar(
                $app,
                new Eligibility(),
                new BarInjector(),
                new SnapshotBuilder($app, $queries, $analyzer, $formatter, $highlighter, $requestReader, $redactor, new ValueRenderer(), new IssueCollector($this->config->basePath)),
                $renderer,
                $this->config->cspNonceKey,
            )
            : null;

        $this->hookResponse($app, $queries, $debugBar);
        $this->protectTracy($keys, $redactor);
        self::registerAssets();

        if ($this->config->exceptionPage) {
            $page = new ExceptionPage(new ExceptionPresenter($redactor, $requestReader, $app, $this->config->basePath), $renderer);
            $urls = new RequestScrubber($requestReader);
            $this->installLogger($page, $urls);

            // Uncaught exceptions must reach our screen, not Flight's
            $app->set('flight.handle_errors', false);
            $screen = new ExceptionScreen($page, $urls);
            $screen->install();
            // Effective only if beforeEnable() ran
            FatalErrorCatcher::attach($screen);
        }
    }

    /**
     * Production: protect logs only.
     *
     * No bar, no panels, no exception screen. Exception files
     * use the kit page, URL secrets are masked, and Flight's
     * uncaught exceptions are logged through Tracy, then
     * shown with DebugConfig::$errorPage when set.
     *
     * @param Engine $app Flight application
     * @return void
     */
    public function protectLogs(Engine $app): void
    {
        $keys = $this->config->sensitiveKeys();
        $redactor = new Redactor($keys, $this->config->maxValueLength);
        $requestReader = new RequestReader($app, $redactor, ServerFilter::fromEnvironment());

        $this->protectTracy($keys, $redactor);

        if ($this->config->exceptionPage) {
            $page = new ExceptionPage(new ExceptionPresenter($redactor, $requestReader, $app, $this->config->basePath), new TemplateRenderer());
            $this->installLogger($page, new RequestScrubber($requestReader));
        }

        $this->logFlightErrors($app);
    }

    /**
     * Kit exception page in log files.
     *
     * @param ExceptionPage   $page Kit exception page
     * @param RequestScrubber $urls Masks URL secrets for Tracy
     * @return void
     */
    private function installLogger(ExceptionPage $page, RequestScrubber $urls): void
    {
        $logger = new ExceptionLogger(Debugger::$logDirectory, Debugger::$email, Debugger::getBlueScreen(), $page, $urls);
        // Same binding as Tracy's default logger
        $logger->directory = &Debugger::$logDirectory;
        $logger->email = &Debugger::$email;
        Debugger::setLogger($logger);
    }

    /**
     * Log Flight-handled exceptions through Tracy.
     *
     * With flight.handle_errors on, Flight catches route exceptions
     * and only calls error_log(): they never reached app/log.
     * The "flight.error" event is kept. The response is the
     * custom error page, or Flight's default 500 page.
     *
     * @param Engine $app Flight application
     * @return void
     */
    private function logFlightErrors(Engine $app): void
    {
        $errorPage = $this->config->errorPage;

        $app->map('error', static function (Throwable $exception) use ($app, $errorPage): void {
            try {
                Debugger::log($exception, ILogger::EXCEPTION);
            } catch (Throwable) {
                // Logging must never hide the original error
            }

            $html = $errorPage !== null ? self::renderErrorPage($errorPage, $exception) : null;
            if ($html === null) {
                $app->_error($exception);

                return;
            }

            $app->triggerEvent('flight.error', $exception);
            $app->response()->cache(0)->clearBody()->status(500)->write($html)->send();
        });
    }

    /**
     * Custom error page HTML, or null.
     *
     * Stray output is dropped; a failing page
     * is logged, never shown.
     *
     * @param Closure(Throwable): string $errorPage Page renderer
     * @param Throwable                  $exception Handled exception
     * @return string|null
     */
    private static function renderErrorPage(Closure $errorPage, Throwable $exception): ?string
    {
        $level = ob_get_level();
        ob_start();

        try {
            return $errorPage($exception);
        } catch (Throwable $failure) {
            try {
                Debugger::log($failure, ILogger::EXCEPTION);
            } catch (Throwable) {
                // Fall back to Flight's page anyway
            }

            return null;
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }

    /**
     * Add theme and htmx fix to Tracy.
     *
     * Call before Debugger::enable(): Tracy serves its assets there.
     *
     * @return void
     */
    public static function registerAssets(): void
    {
        $css = realpath(self::THEME_FILE);
        if ($css !== false && ! in_array($css, Debugger::$customCssFiles, true)) {
            Debugger::$customCssFiles[] = $css;
        }

        $js = realpath(self::HTMX_FILE);
        if ($js !== false && ! in_array($js, Debugger::$customJsFiles, true)) {
            Debugger::$customJsFiles[] = $js;
        }
    }

    /**
     * Snapshot SQL, then inject the bar.
     *
     * Runs before the body is sent, so before APM flushes
     * the query log. Hooked per request for worker mode.
     *
     * @param Engine         $app      Flight application
     * @param QueryLogReader $queries  Reader to snapshot
     * @param DebugBar|null  $debugBar Bar to inject, if enabled
     * @return void
     */
    private function hookResponse(Engine $app, QueryLogReader $queries, ?DebugBar $debugBar): void
    {
        $app->onEvent('flight.request.received', static function () use ($app, $queries, $debugBar): void {
            $app->response()->addResponseBodyCallback(static function (string $body) use ($queries, $debugBar): string {
                $queries->capture();

                return $debugBar !== null ? $debugBar->handle($body) : $body;
            });
        });
    }

    /**
     * Make Tracy mask the same data.
     *
     * The scrubber also covers BlueScreen files in the log directory.
     *
     * @param string[] $keys     Lowercased sensitive keys
     * @param Redactor $redactor Rules for the scrubber
     * @return void
     */
    private function protectTracy(array $keys, Redactor $redactor): void
    {
        $blueScreen = Debugger::getBlueScreen();
        $blueScreen->keysToHide = array_values(array_unique([...$blueScreen->keysToHide, ...$keys]));
        Debugger::$keysToHide = array_values(array_unique([...Debugger::$keysToHide, ...$keys]));

        $previous = $blueScreen->scrubber;
        $ours = $redactor->scrubber();
        $blueScreen->scrubber = static fn (int|string $key, mixed $value = null, ?string $class = null): bool => ($previous !== null && $previous($key, $value, $class)) || $ours($key, $value, $class);
    }
}
