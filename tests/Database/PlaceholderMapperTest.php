<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Database;

use Juksgraphic\FlightDebug\Database\PlaceholderMapper;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PlaceholderMapperTest extends TestCase
{
    private PlaceholderMapper $mapper;

    protected function setUp(): void
    {
        $this->mapper = new PlaceholderMapper();
    }

    #[Test]
    public function mapsComparisons(): void
    {
        $sql = 'select * from `users` where `email` = ? and `users`.`password` <> ? limit ?';

        self::assertSame(['`email`', '`users`.`password`', null], $this->mapper->columns($sql));
    }

    #[Test]
    public function mapsLikeInAndBetween(): void
    {
        $sql = 'select * from t where name not like ? and id in (?, ?, ?) and age between ? and ?';

        self::assertSame(['name', 'id', 'id', 'id', 'age', 'age'], $this->mapper->columns($sql));
    }

    #[Test]
    public function mapsUpdateSet(): void
    {
        $sql = 'update `users` set `password` = ?, `updated_at` = ? where `id` = ?';

        self::assertSame(['`password`', '`updated_at`', '`id`'], $this->mapper->columns($sql));
    }

    #[Test]
    public function mapsMultiRowInsert(): void
    {
        $sql = 'insert into `users` (`email`, `password`) values (?, ?), (?, ?)';

        self::assertSame(['`email`', '`password`', '`email`', '`password`'], $this->mapper->columns($sql));
    }

    #[Test]
    public function ignoresQuestionMarksInLiterals(): void
    {
        $sql = "select * from t where note = 'why?' and token = ? and x = 'it''s ?'";

        self::assertSame(['token'], $this->mapper->columns($sql));
    }

    #[Test]
    public function returnsEmptyWithoutPlaceholders(): void
    {
        self::assertSame([], $this->mapper->columns('select 1'));
    }
}
