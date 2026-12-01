<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Logs;

use Juksgraphic\FlightDebug\Logs\LogQuery;
use Juksgraphic\FlightDebug\Logs\LogReader;
use Juksgraphic\FlightDebug\Logs\ReverseLineReader;
use Juksgraphic\FlightDebug\Redactor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LogReaderTest extends TestCase
{
    private const string EXCEPTION_PAGE = 'exception--2026-11-30--10-15--0123456789.html';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/jg-logs-' . bin2hex(random_bytes(6));
        mkdir($this->dir);

        file_put_contents($this->dir . '/exception.log', implode("\n", [
            '[2026-11-30 10-15-02] RuntimeException: Boom in /app/Billing.php:10  @  https://site.test/invoice?token=url-secret  @@  ' . self::EXCEPTION_PAGE,
            '[2026-11-30 10-20-00] LogicException: Linked file is gone  @  CLI (PID: 42): runway seed  @@  exception--2026-11-30--10-20--aaaaaaaaaa.html',
        ]) . "\n");
        file_put_contents($this->dir . '/error.log', implode("\n", [
            '[2026-11-29 08-00-00] PHP Warning: Undefined variable $x in /app/a.php:3  @  https://site.test/users ',
            'this line is malformed',
            '[2026-12-01 09-30-00] Login failed password=hunter2 for admin  @  https://site.test/admin/login ',
        ]) . "\n");
        file_put_contents($this->dir . '/worker.log', "[2026-12-01 09-00-00] not a Tracy level file\n");
        file_put_contents($this->dir . '/' . self::EXCEPTION_PAGE, '<html><title>Boom</title></html>');
        file_put_contents($this->dir . '/exception--2026-11-30--10-15--0123456789--tracy.html', '<html>tracy</html>');
        file_put_contents($this->dir . '/exception--2026-11-03--05-40--bbbbbbbbbb.html', '<html>legacy tracy page</html>');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    #[Test]
    public function mergesLevelFilesNewestFirst(): void
    {
        $result = LogReader::forDirectory($this->dir)->read(new LogQuery());

        self::assertSame(5, $result->total);
        self::assertSame('Login failed password=' . Redactor::MASK . ' for admin', $result->entries[0]->message);
        self::assertSame(['exception' => 2, 'error' => 3], array_filter($result->levelCounts));
        self::assertFalse($result->truncated);
    }

    #[Test]
    public function stripsTheProjectRootFromPaths(): void
    {
        $reader = LogReader::forDirectory($this->dir, new \Juksgraphic\FlightDebug\DebugConfig(basePath: '/app'));
        $warning = $reader->read(LogQuery::fromArray(['q' => 'Undefined variable']))->entries[0];

        self::assertSame('PHP Warning: Undefined variable $x in a.php:3', $warning->message);
    }

    #[Test]
    public function keepsMalformedLinesAndIgnoresUnknownFiles(): void
    {
        $messages = array_map(static fn ($e): string => $e->message, LogReader::forDirectory($this->dir)->read(new LogQuery())->entries);

        self::assertContains('this line is malformed', $messages);
        self::assertNotContains('not a Tracy level file', $messages);
    }

    #[Test]
    public function parsesSourceAndExceptionLinks(): void
    {
        $entries = LogReader::forDirectory($this->dir)->read(new LogQuery(level: 'exception'))->entries;

        self::assertSame('cli', $entries[0]->sourceType);
        self::assertNull($entries[0]->exceptionFile, 'Missing file must not be linked');
        self::assertSame('web', $entries[1]->sourceType);
        self::assertSame('https://site.test/invoice?token=' . Redactor::MASK, $entries[1]->source);
        self::assertSame(self::EXCEPTION_PAGE, $entries[1]->exceptionFile);
    }

    #[Test]
    public function filtersBySearchSourceAndDates(): void
    {
        $reader = LogReader::forDirectory($this->dir);

        self::assertSame(1, $reader->read(LogQuery::fromArray(['q' => 'BOOM']))->total);
        self::assertSame(1, $reader->read(LogQuery::fromArray(['source' => 'cli']))->total);
        self::assertSame(1, $reader->read(LogQuery::fromArray(['from' => '2026-12-01']))->total);
        self::assertSame(1, $reader->read(LogQuery::fromArray(['until' => '2026-11-29']))->total);
    }

    #[Test]
    public function paginatesAndClampsThePage(): void
    {
        $reader = LogReader::forDirectory($this->dir);
        $page = $reader->read(new LogQuery(page: 99, perPage: 25));

        self::assertSame(1, $page->page);
        self::assertSame(1, $page->totalPages());
    }

    #[Test]
    public function sanitizesRawInput(): void
    {
        $query = LogQuery::fromArray(['level' => '../etc', 'source' => 'ftp', 'per_page' => '9999', 'page' => '-3', 'from' => '2026-13-99x']);

        self::assertNull($query->level);
        self::assertNull($query->source);
        self::assertSame(50, $query->perPage);
        self::assertSame(1, $query->page);
        self::assertNull($query->from);
    }

    #[Test]
    public function groupsExceptionFilesAndRefusesTraversal(): void
    {
        $reader = LogReader::forDirectory($this->dir);
        $exceptions = $reader->exceptions();

        self::assertCount(2, $exceptions);
        self::assertSame(self::EXCEPTION_PAGE, $exceptions[0]['name']);
        self::assertSame('Boom', $exceptions[0]['title']);
        self::assertSame('exception--2026-11-03--05-40--bbbbbbbbbb.html', $exceptions[1]['title'], 'No <title>: file name');
        self::assertSame('exception--2026-11-30--10-15--0123456789--tracy.html', $exceptions[0]['tracyName']);
        self::assertNull($exceptions[1]['tracyName']);

        self::assertNotNull($reader->exceptionFile(self::EXCEPTION_PAGE));
        self::assertNull($reader->exceptionFile('../' . self::EXCEPTION_PAGE));
        self::assertNull($reader->exceptionFile('exception.log'));
        self::assertNull($reader->exceptionFile('/etc/passwd'));
    }

    #[Test]
    public function reportsTruncatedScanWindow(): void
    {
        $reader = new LogReader(
            new \Juksgraphic\FlightDebug\Logs\LogDirectory($this->dir),
            new \Juksgraphic\FlightDebug\Logs\LogLineParser(new Redactor([]), new \Juksgraphic\FlightDebug\Logs\LogDirectory($this->dir)),
            new ReverseLineReader(),
            1,
        );

        $result = $reader->read(new LogQuery());

        self::assertTrue($result->truncated);
        self::assertSame(2, $result->total, 'One line per level file');
    }
}
