<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Database;

use Juksgraphic\FlightDebug\Database\SqlHighlighter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SqlHighlighterTest extends TestCase
{
    private SqlHighlighter $highlighter;

    protected function setUp(): void
    {
        $this->highlighter = new SqlHighlighter();
    }

    #[Test]
    public function highlightsKeywordsNumbersAndStrings(): void
    {
        $html = $this->highlighter->highlight("select * from users where id = 7 and name = 'Ann' limit 1");

        self::assertStringContainsString('<span class="jg-sql-kw">select</span>', $html);
        self::assertStringContainsString('<span class="jg-sql-num">7</span>', $html);
        self::assertStringContainsString('<span class="jg-sql-str">&apos;Ann&apos;</span>', $html);
    }

    #[Test]
    public function neverHighlightsInsideQuotes(): void
    {
        $html = $this->highlighter->highlight("select `order`, \"group\" from t where note = 'select 1 from x'");

        self::assertStringContainsString('`order`', $html);
        self::assertStringContainsString('&quot;group&quot;', $html);
        self::assertStringContainsString('<span class="jg-sql-str">&apos;select 1 from x&apos;</span>', $html);
    }

    #[Test]
    public function flagsMaskedValues(): void
    {
        $html = $this->highlighter->highlight("update users set password = '••••••'");

        self::assertStringContainsString('<span class="jg-sql-mask">&apos;••••••&apos;</span>', $html);
    }

    #[Test]
    public function escapesHtml(): void
    {
        $html = $this->highlighter->highlight("select '<script>alert(1)</script>' as x, a < 2");

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;', $html);
    }

    #[Test]
    public function leavesIdentifierDigitsAlone(): void
    {
        $html = $this->highlighter->highlight('select t1.col2 from table3');

        self::assertStringNotContainsString('jg-sql-num', $html);
    }
}
