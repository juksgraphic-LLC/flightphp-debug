<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Database;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Juksgraphic\FlightDebug\Database\QueryLogReader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QueryLogReaderTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $capsule = new Capsule();
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->connection = $capsule->getConnection();
    }

    #[Test]
    public function enablesTheNativeLog(): void
    {
        (new QueryLogReader($this->connection))->enable();

        self::assertTrue($this->connection->logging());
    }

    #[Test]
    public function readsLiveLogWithoutSnapshot(): void
    {
        $reader = $this->enabledReader();
        $this->connection->select('select ? as a', [1]);

        $records = $reader->records();

        self::assertCount(1, $records);
        self::assertSame('select ? as a', $records[0]->sql);
        self::assertSame([1], $records[0]->bindings);
    }

    #[Test]
    public function keepsSnapshotWhenLogIsFlushed(): void
    {
        $reader = $this->enabledReader();
        $this->connection->select('select 1');
        $reader->capture();

        $this->connection->flushQueryLog(); // what APM does
        $this->connection->select('select 2');

        self::assertSame(['select 1', 'select 2'], $this->sqlOf($reader));
    }

    #[Test]
    public function avoidsDuplicatesWhenLogIsNotFlushed(): void
    {
        $reader = $this->enabledReader();
        $this->connection->select('select 1');
        $reader->capture();
        $this->connection->select('select 2');

        self::assertSame(['select 1', 'select 2'], $this->sqlOf($reader));
    }

    /**
     * Reader with logging on.
     *
     * @return QueryLogReader
     */
    private function enabledReader(): QueryLogReader
    {
        $reader = new QueryLogReader($this->connection);
        $reader->enable();

        return $reader;
    }

    /**
     * SQL strings read by the reader.
     *
     * @param QueryLogReader $reader Reader under test
     * @return list<string>
     */
    private function sqlOf(QueryLogReader $reader): array
    {
        return array_map(static fn ($record): string => $record->sql, $reader->records());
    }
}
