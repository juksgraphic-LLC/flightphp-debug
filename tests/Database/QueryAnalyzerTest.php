<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Database;

use Juksgraphic\FlightDebug\Database\QueryAnalyzer;
use Juksgraphic\FlightDebug\Database\QueryRecord;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QueryAnalyzerTest extends TestCase
{
    #[Test]
    public function computesTotalsRepeatsAndSlowQueries(): void
    {
        $report = (new QueryAnalyzer(100.0))->analyze([
            new QueryRecord('select * from posts', [], 2.5),
            new QueryRecord('select * from users where id = ?', [1], 1.0),
            new QueryRecord('select * from users where id = ?', [2], 1.5),
            new QueryRecord('select * from users where id = ?', [3], 100.0),
        ]);

        self::assertSame(4, $report->count());
        self::assertEqualsWithDelta(105.0, $report->totalMs, 0.0001);
        self::assertSame(1, $report->repetitionsOf(0));
        self::assertSame(3, $report->repetitionsOf(1));
        self::assertSame(2, $report->extraExecutions());
        self::assertFalse($report->isSlow(2));
        self::assertTrue($report->isSlow(3));
        self::assertTrue($report->hasIssues());
    }

    #[Test]
    public function reportsNoIssuesForCleanRequest(): void
    {
        $report = (new QueryAnalyzer(100.0))->analyze([new QueryRecord('select 1', [], 0.2)]);

        self::assertFalse($report->hasIssues());
        self::assertSame(0, $report->extraExecutions());
    }

    #[Test]
    public function handlesEmptyRequest(): void
    {
        $report = (new QueryAnalyzer(100.0))->analyze([]);

        self::assertSame(0, $report->count());
        self::assertSame(0.0, $report->totalMs);
    }
}
