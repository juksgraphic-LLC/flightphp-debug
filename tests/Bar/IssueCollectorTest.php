<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Bar;

use Juksgraphic\FlightDebug\Bar\IssueCollector;
use Juksgraphic\FlightDebug\Database\QueryAnalyzer;
use Juksgraphic\FlightDebug\Database\QueryRecord;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class IssueCollectorTest extends TestCase
{
    #[Test]
    public function turnsTracyWarningsIntoIssues(): void
    {
        $issues = (new IssueCollector('/var/www'))->collect(null, [], [
            '/var/www/app/controllers/Home.php|12|Warning: Undefined variable $x' => 3,
        ]);

        self::assertCount(1, $issues);
        self::assertSame('warning', $issues[0]['type']);
        self::assertSame('Warning: Undefined variable $x', $issues[0]['title']);
        self::assertSame('app/controllers/Home.php:12', $issues[0]['location']);
        self::assertSame(3, $issues[0]['count']);
    }

    #[Test]
    public function reportsRepeatedAndSlowQueries(): void
    {
        $report = (new QueryAnalyzer(100.0))->analyze([
            new QueryRecord('select * from posts where user_id = ?', [1], 1.0),
            new QueryRecord('select * from posts where user_id = ?', [2], 1.0),
            new QueryRecord('select * from users', [], 150.0),
        ]);

        $issues = (new IssueCollector())->collect($report, [0 => '<sql 0>', 2 => '<sql 2>'], []);

        self::assertSame(['repeated', 'slow'], array_column($issues, 'type'));
        self::assertSame('Same query executed 2× (possible N+1)', $issues[0]['title']);
        self::assertSame('<sql 0>', $issues[0]['sqlHtml']);
        self::assertSame('Slow query: 150.0 ms', $issues[1]['title']);
        self::assertSame('<sql 2>', $issues[1]['sqlHtml']);
    }

    #[Test]
    public function returnsNothingForCleanRequests(): void
    {
        $report = (new QueryAnalyzer(100.0))->analyze([new QueryRecord('select 1', [], 0.1)]);

        self::assertSame([], (new IssueCollector())->collect($report, [], []));
    }
}
