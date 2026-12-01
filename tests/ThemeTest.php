<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests;

use flight\Engine;
use Illuminate\Database\Capsule\Manager as Capsule;
use Juksgraphic\FlightDebug\DebugConfig;
use Juksgraphic\FlightDebug\DebugServiceProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tracy\Debugger;

final class ThemeTest extends TestCase
{
    private const string PACKAGE = __DIR__ . '/..';

    #[Test]
    public function registersThemeOnceInTracy(): void
    {
        $capsule = new Capsule();
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $provider = new DebugServiceProvider(new DebugConfig(exceptionPage: false, databasePanelId: 'jg-theme-db', requestPanelId: 'jg-theme-req', flightPanelId: 'jg-theme-fl'));

        $provider->register(new Engine(), $capsule->getConnection());
        $provider->register(new Engine(), $capsule->getConnection());

        $theme = realpath(DebugServiceProvider::THEME_FILE);
        $htmx = realpath(DebugServiceProvider::HTMX_FILE);
        self::assertNotFalse($theme);
        self::assertNotFalse($htmx);
        self::assertSame(1, count(array_keys(Debugger::$customCssFiles, $theme, true)));
        self::assertSame(1, count(array_keys(Debugger::$customJsFiles, $htmx, true)));
    }

    #[Test]
    public function htmxFixMountsTracyOutsideBody(): void
    {
        $js = (string) file_get_contents(DebugServiceProvider::HTMX_FILE);

        self::assertStringContainsString('document.documentElement', $js);
        self::assertStringContainsString('Debug.init = function', $js);
        self::assertStringContainsString('Debug.loadScript = function', $js);
        self::assertStringNotContainsString('document.body', $js);
    }

    #[Test]
    public function templatesUseClassesNotInlineStyles(): void
    {
        foreach (glob(self::PACKAGE . '/templates/*.phtml') ?: [] as $template) {
            self::assertStringNotContainsString('style=', (string) file_get_contents($template), basename($template));
        }
    }

    #[Test]
    public function themeFollowsKitTokensAndDarkClass(): void
    {
        $css = (string) file_get_contents(DebugServiceProvider::THEME_FILE);

        self::assertStringContainsString('var(--color-primary,', $css);
        self::assertStringContainsString('html.dark #tracy-debug', $css);
        self::assertStringNotContainsString('prefers-color-scheme', $css);
    }
}
