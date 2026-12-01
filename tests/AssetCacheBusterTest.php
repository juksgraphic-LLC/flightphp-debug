<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests;

use Juksgraphic\FlightDebug\Tracy\AssetCacheBuster;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tracy\Debugger;

final class AssetCacheBusterTest extends TestCase
{
    /** @var string[] */
    private array $css;

    protected function setUp(): void
    {
        $this->css = Debugger::$customCssFiles;
    }

    protected function tearDown(): void
    {
        Debugger::$customCssFiles = $this->css;
    }

    #[Test]
    public function appendsTheVersionToTheUri(): void
    {
        self::assertSame('/admin?_jg_assets=abc', AssetCacheBuster::withVersion('/admin', 'abc'));
        self::assertSame('/admin?page=2&_jg_assets=abc', AssetCacheBuster::withVersion('/admin?page=2', 'abc'));
    }

    #[Test]
    public function neverAppendsTwice(): void
    {
        $uri = AssetCacheBuster::withVersion('/admin', 'abc');

        self::assertSame($uri, AssetCacheBuster::withVersion($uri, 'def'));
    }

    #[Test]
    public function versionChangesWithCustomFiles(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'jg-css');
        Debugger::$customCssFiles = [$file];

        file_put_contents($file, '.a { color: red }');
        $before = AssetCacheBuster::version();
        file_put_contents($file, '.a { color: blue }');
        $after = AssetCacheBuster::version();
        unlink($file);

        self::assertNotSame($before, $after);
        self::assertSame(12, strlen($after));
    }
}
