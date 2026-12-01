<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug;

use flight\Engine;
use Illuminate\Database\Connection;
use Juksgraphic\FlightDebug\Database\PlaceholderMapper;
use Juksgraphic\FlightDebug\Database\QueryAnalyzer;
use Juksgraphic\FlightDebug\Database\QueryFormatter;
use Juksgraphic\FlightDebug\Database\QueryLogReader;
use Juksgraphic\FlightDebug\Http\RequestReader;
use Juksgraphic\FlightDebug\Http\ServerFilter;
use Juksgraphic\FlightDebug\Tracy\DatabasePanel;
use Juksgraphic\FlightDebug\Tracy\FlightVarsPanel;
use Juksgraphic\FlightDebug\Tracy\RequestPanel;
use Juksgraphic\FlightDebug\Tracy\TemplateRenderer;
use Tracy\Debugger;

/**
 * Package entry point, wires everything.
 */
final class DebugServiceProvider
{
    /**
     * Build the provider.
     *
     * @param DebugConfig $config Package options
     */
    public function __construct(private readonly DebugConfig $config = new DebugConfig())
    {
    }

    /**
     * Register panels and hooks.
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
        $bar = Debugger::getBar();

        $bar->addPanel($this->databasePanel($app, $connection, $redactor, $renderer), $this->config->databasePanelId);
        $bar->addPanel(
            new RequestPanel(new RequestReader($app, $redactor, ServerFilter::fromEnvironment()), $renderer),
            $this->config->requestPanelId,
        );
        $bar->addPanel(new FlightVarsPanel($app, $redactor, $renderer), $this->config->flightPanelId);

        $this->protectTracy($keys, $redactor);
    }

    /**
     * Build the SQL panel and its snapshot hook.
     *
     * @param Engine           $app        Flight application
     * @param Connection       $connection Eloquent connection
     * @param Redactor         $redactor   Masks sensitive values
     * @param TemplateRenderer $renderer   Template renderer
     * @return DatabasePanel
     */
    private function databasePanel(Engine $app, Connection $connection, Redactor $redactor, TemplateRenderer $renderer): DatabasePanel
    {
        $reader = new QueryLogReader($connection);
        $reader->enable();
        $this->captureBeforeSend($app, $reader);

        return new DatabasePanel(
            $reader,
            new QueryAnalyzer($this->config->slowQueryMs),
            new QueryFormatter($connection, $redactor, new PlaceholderMapper()),
            $renderer,
        );
    }

    /**
     * Snapshot the log before APM flushes it.
     *
     * Hooked per request: Flight recreates the response in worker mode.
     *
     * @param Engine         $app    Flight application
     * @param QueryLogReader $reader Reader to snapshot
     * @return void
     */
    private function captureBeforeSend(Engine $app, QueryLogReader $reader): void
    {
        $app->onEvent('flight.request.received', static function () use ($app, $reader): void {
            $app->response()->addResponseBodyCallback(static function (string $body) use ($reader): string {
                $reader->capture();

                return $body;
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
