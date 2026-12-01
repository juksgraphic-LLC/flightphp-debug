<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Database;

use Illuminate\Database\Capsule\Manager as Capsule;
use Juksgraphic\FlightDebug\Database\PlaceholderMapper;
use Juksgraphic\FlightDebug\Database\QueryFormatter;
use Juksgraphic\FlightDebug\Database\QueryRecord;
use Juksgraphic\FlightDebug\DebugConfig;
use Juksgraphic\FlightDebug\Redactor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QueryFormatterTest extends TestCase
{
    private QueryFormatter $formatter;

    protected function setUp(): void
    {
        $capsule = new Capsule();
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);

        $this->formatter = new QueryFormatter(
            $capsule->getConnection(),
            new Redactor((new DebugConfig())->sensitiveKeys(), 100),
            new PlaceholderMapper(),
        );
    }

    #[Test]
    public function inlinesBindingsAndMasksSecrets(): void
    {
        $record = new QueryRecord(
            'update "users" set "password" = ?, "name" = ? where "id" = ?',
            ['hash$2y$10', "O'Brien", 7],
            1.0,
        );

        self::assertSame(
            "update \"users\" set \"password\" = '••••••', \"name\" = 'O''Brien' where \"id\" = 7",
            $this->formatter->format($record),
        );
    }

    #[Test]
    public function masksInsertedSecretsByPosition(): void
    {
        $record = new QueryRecord('insert into "users" ("email", "remember_token") values (?, ?)', ['a@b.c', 'tok'], 1.0);

        self::assertSame(['a@b.c', '••••••'], $this->formatter->safeBindings($record));
    }

    #[Test]
    public function returnsSqlAsIsWithoutBindings(): void
    {
        self::assertSame('select 1', $this->formatter->format(new QueryRecord('select 1', [], 0.1)));
    }
}
