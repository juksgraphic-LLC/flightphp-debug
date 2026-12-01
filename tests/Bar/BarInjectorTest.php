<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Bar;

use Juksgraphic\FlightDebug\Bar\BarInjector;
use Juksgraphic\FlightDebug\Bar\Eligibility;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BarInjectorTest extends TestCase
{
    #[Test]
    public function insertsBeforeLastBodyTag(): void
    {
        $body = "<html><body><pre>&lt;/body&gt; </body></pre></BODY></html>";

        $result = (new BarInjector())->inject($body, '<div id="bar"></div>');

        self::assertSame(
            "<html><body><pre>&lt;/body&gt; </body></pre>" . Eligibility::MARKER . "\n<div id=\"bar\"></div>\n</BODY></html>",
            $result,
        );
    }

    #[Test]
    public function leavesBodyWithoutTagUntouched(): void
    {
        self::assertSame('<div>x</div>', (new BarInjector())->inject('<div>x</div>', '<bar>'));
    }
}
