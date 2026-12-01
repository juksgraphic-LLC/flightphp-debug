<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests;

use DateTimeImmutable;
use Juksgraphic\FlightDebug\DebugConfig;
use Juksgraphic\FlightDebug\Redactor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RedactorTest extends TestCase
{
    private Redactor $redactor;

    protected function setUp(): void
    {
        $this->redactor = new Redactor((new DebugConfig())->sensitiveKeys(), 10);
    }

    /**
     * Sensitive column names.
     *
     * @return array<string, array{string}>
     */
    public static function sensitiveKeys(): array
    {
        return [
            'exact' => ['password'],
            'uppercase' => ['PASSWORD'],
            'quoted with table' => ['`users`.`password`'],
            'segment prefix' => ['password_hash'],
            'segment suffix' => ['remember_token'],
            'leading underscore' => ['_token'],
            'compound key' => ['api_key'],
        ];
    }

    #[Test]
    #[DataProvider('sensitiveKeys')]
    public function masksSensitiveKeys(string $key): void
    {
        self::assertTrue($this->redactor->isSensitive($key));
        self::assertSame(Redactor::MASK, $this->redactor->value($key, 'secret-value'));
    }

    #[Test]
    public function keepsOrdinaryKeys(): void
    {
        foreach (['email', 'name', '`users`.`id`', 'access', 'shipping', null] as $key) {
            self::assertFalse($this->redactor->isSensitive($key), (string) $key);
        }

        self::assertSame('a@b.c', $this->redactor->value('email', 'a@b.c'));
    }

    #[Test]
    public function honoursExtraKeys(): void
    {
        $redactor = new Redactor((new DebugConfig(extraSensitiveKeys: ['SIRET']))->sensitiveKeys());

        self::assertTrue($redactor->isSensitive('siret'));
    }

    #[Test]
    public function truncatesLongStrings(): void
    {
        self::assertSame('0123456789…', $this->redactor->value(null, '0123456789ABC'));
        self::assertSame('éééééééééé…', $this->redactor->value(null, str_repeat('é', 12)));
    }

    #[Test]
    public function describesBinaryAndObjects(): void
    {
        self::assertSame('[binary 2 bytes]', $this->redactor->value(null, "\xff\xfe"));
        $wide = new Redactor([], 100);
        self::assertSame('2026-11-30 10:00:00', $wide->value(null, new DateTimeImmutable('2026-11-30 10:00:00')));
        self::assertSame('[stdClass]', $this->redactor->value(null, new \stdClass()));
    }

    #[Test]
    public function treatsHyphensLikeUnderscores(): void
    {
        foreach (['Cookie', 'Set-Cookie', 'X-Api-Key', 'X-Csrf-Token', 'Proxy-Authorization', 'JWT_SECRET', 'DB_PASSWORD'] as $key) {
            self::assertTrue($this->redactor->isSensitive($key), $key);
        }

        self::assertFalse($this->redactor->isSensitive('Content-Type'));
    }

    #[Test]
    public function redactsNestedArrays(): void
    {
        $config = [
            'database' => ['host' => 'db', 'password' => 'p'],
            'smtp' => ['email' => 'a@b.c', 'password' => 'p'],
            'google' => ['client_secret' => 's'],
            'deep' => ['l1' => ['l2' => ['l3' => ['l4' => ['l5' => 'x']]]]],
        ];

        $safe = $this->redactor->redact($config);

        self::assertSame(['host' => 'db', 'password' => Redactor::MASK], $safe['database']);
        self::assertSame(Redactor::MASK, $safe['smtp']['password']);
        self::assertSame(Redactor::MASK, $safe['google']['client_secret']);
        self::assertSame('[array 1 items]', $safe['deep']['l1']['l2']['l3']['l4']);
    }

    #[Test]
    public function limitsItemsPerLevel(): void
    {
        $safe = (new Redactor([], 100, 5, 2))->redact(['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4]);

        self::assertSame(['a' => 1, 'b' => 2, '…' => '2 more items'], $safe);
    }

    #[Test]
    public function redactsKeyValuePairsInText(): void
    {
        $redactor = new Redactor((new DebugConfig())->sensitiveKeys());

        self::assertSame(
            'GET /reset?token=' . Redactor::MASK . '&page=2 failed for password=' . Redactor::MASK . ' user=ada',
            $redactor->redactText('GET /reset?token=abc&page=2 failed for password=hunter2 user=ada'),
        );
        self::assertSame('a == b, x=1', $redactor->redactText('a == b, x=1'));
    }

    #[Test]
    public function countsMaskedValues(): void
    {
        $safe = $this->redactor->redact(['password' => 'a', 'nested' => ['token' => 'b', 'name' => 'c']]);

        self::assertSame(2, Redactor::countMasked($safe));
    }

    #[Test]
    public function providesTracyScrubber(): void
    {
        $scrubber = $this->redactor->scrubber();

        self::assertTrue($scrubber('JWT_SECRET', 'x', null));
        self::assertFalse($scrubber('REQUEST_URI', '/', null));
        self::assertFalse($scrubber(0, 'x', null));
    }

    #[Test]
    public function keepsScalarsUntouched(): void
    {
        self::assertSame(42, $this->redactor->value('id', 42));
        self::assertTrue($this->redactor->value('active', true));
        self::assertNull($this->redactor->value('deleted_at', null));
    }
}
