<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Logs;

use Juksgraphic\FlightDebug\Logs\ReverseLineReader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReverseLineReaderTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'jg-rev-');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    #[Test]
    public function readsNewestFirstAcrossChunkBoundaries(): void
    {
        // ~200 KB: several 64 KB chunks, lines cut at chunk edges
        $lines = array_map(static fn (int $i): string => "line {$i} " . str_repeat('x', 180), range(1, 1000));
        file_put_contents($this->file, implode("\r\n", $lines) . "\n\n");

        $result = (new ReverseLineReader())->read($this->file, 1000);

        self::assertCount(1000, $result['lines']);
        self::assertSame($lines[999], $result['lines'][0]);
        self::assertSame($lines[0], $result['lines'][999]);
        self::assertFalse($result['truncated']);
    }

    #[Test]
    public function stopsAtTheLimit(): void
    {
        file_put_contents($this->file, "a\nb\nc\n");

        self::assertSame(['lines' => ['c', 'b'], 'truncated' => true], (new ReverseLineReader())->read($this->file, 2));
    }

    #[Test]
    public function handlesEmptyAndMissingFiles(): void
    {
        $reader = new ReverseLineReader();

        self::assertSame(['lines' => [], 'truncated' => false], $reader->read($this->file, 10));
        self::assertSame(['lines' => [], 'truncated' => false], $reader->read($this->file . '-missing', 10));
    }
}
