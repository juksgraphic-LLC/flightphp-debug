<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests;

use flight\Engine;
use Illuminate\Database\Capsule\Manager as Capsule;
use Juksgraphic\FlightDebug\DebugConfig;
use Juksgraphic\FlightDebug\DebugServiceProvider;
use Juksgraphic\FlightDebug\Tracy\DatabasePanel;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tracy\Debugger;

final class DebugServiceProviderTest extends TestCase
{
    #[Test]
    public function registersPanelAndSharesKeys(): void
    {
        $capsule = new Capsule();
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $connection = $capsule->getConnection();

        (new DebugServiceProvider(new DebugConfig(exceptionPage: false, databasePanelId: 'jg-test-db')))
            ->register(new Engine(), $connection);

        $panel = Debugger::getBar()->getPanel('jg-test-db');

        self::assertInstanceOf(DatabasePanel::class, $panel);
        self::assertTrue($connection->logging());
        self::assertContains('token', Debugger::getBlueScreen()->keysToHide);
        self::assertContains('token', Debugger::$keysToHide);
    }

    #[Test]
    public function replacesRequestAndFlightPanelsSafely(): void
    {
        $capsule = new Capsule();
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $app = new Engine();
        $app->set('config', ['database' => ['password' => 'db-pass-value'], 'jwt_secret' => 'jwt-value', 'name' => 'Kit']);

        (new DebugServiceProvider(new DebugConfig(
            exceptionPage: false,
            databasePanelId: 'jg-db',
            requestPanelId: 'jg-request',
            flightPanelId: 'jg-flight',
        )))->register($app, $capsule->getConnection());

        $flight = Debugger::getBar()->getPanel('jg-flight')->getPanel();
        self::assertStringNotContainsString('db-pass-value', $flight);
        self::assertStringNotContainsString('jwt-value', $flight);
        self::assertStringContainsString('Kit', $flight);

        $request = Debugger::getBar()->getPanel('jg-request');
        self::assertStringContainsString('Summary', $request->getPanel());
        self::assertStringContainsString('tracy-label', $request->getTab());

        $scrubber = Debugger::getBlueScreen()->scrubber;
        self::assertTrue($scrubber('SMTP_PASSWORD', 'x', null));
    }

    #[Test]
    public function rendersQueriesWithMaskedValues(): void
    {
        $capsule = new Capsule();
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $connection = $capsule->getConnection();

        (new DebugServiceProvider(new DebugConfig(exceptionPage: false, databasePanelId: 'jg-test-render')))
            ->register(new Engine(), $connection);

        $connection->select('select ? as password', ['ignored']);
        $connection->select('select 1 where 1 = ?', [1]);
        $connection->select('select 1 where 1 = ?', [2]);

        $panel = Debugger::getBar()->getPanel('jg-test-render');

        self::assertStringContainsString('3 queries', $panel->getTab());
        $html = $panel->getPanel();
        self::assertStringContainsString('1 repeated · possible N+1', $html);
        self::assertStringContainsString('Same SQL executed 2×', $html);
        self::assertStringNotContainsString('<script', $html);
    }
}
