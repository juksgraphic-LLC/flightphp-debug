<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Bar;

use Juksgraphic\FlightDebug\Bar\ValueRenderer;
use Juksgraphic\FlightDebug\Redactor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ValueRendererTest extends TestCase
{
    private ValueRenderer $renderer;

    protected function setUp(): void
    {
        $this->renderer = new ValueRenderer();
    }

    #[Test]
    public function rendersScalarsWithTypes(): void
    {
        self::assertSame('<span class="jg-v-null">null</span>', $this->renderer->render(null));
        self::assertSame('<span class="jg-v-bool">false</span>', $this->renderer->render(false));
        self::assertSame('<span class="jg-v-num">42</span>', $this->renderer->render(42));
        self::assertStringContainsString('jg-v-mask', $this->renderer->render(Redactor::MASK));
    }

    #[Test]
    public function escapesEverything(): void
    {
        $html = $this->renderer->render(['<b>key</b>' => '<script>alert(1)</script>']);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<b>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    #[Test]
    public function rendersArraysAsTrees(): void
    {
        $html = $this->renderer->render(['a' => 1, 'nested' => ['b' => 2]]);

        self::assertStringStartsWith('<details class="jg-v-tree" open><summary>array (2)</summary>', $html);
        self::assertStringContainsString('<details class="jg-v-tree"><summary>array (1)</summary>', $html);
        self::assertSame('<span class="jg-v-empty">[]</span>', $this->renderer->render([]));
    }

    #[Test]
    public function collapsesLargeArrays(): void
    {
        $html = $this->renderer->render(range(1, 20));

        self::assertStringStartsWith('<details class="jg-v-tree"><summary>array (20)</summary>', $html);
    }
}
