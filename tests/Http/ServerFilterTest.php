<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Http;

use Juksgraphic\FlightDebug\Http\ServerFilter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ServerFilterTest extends TestCase
{
    #[Test]
    public function keepsRequestKeysOnly(): void
    {
        $server = [
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/login',
            'SERVER_NAME' => 'localhost',
            'REMOTE_ADDR' => '127.0.0.1',
            'QUERY_STRING' => 'a=1',
            'HTTP_COOKIE' => 'PHPSESSID=abc',
            'PATH' => '/usr/bin',
            'JWT_SECRET' => 'top-secret',
            0 => 'numeric key',
        ];

        $kept = (new ServerFilter([]))->filter($server);

        self::assertSame(['QUERY_STRING', 'REMOTE_ADDR', 'REQUEST_METHOD', 'REQUEST_URI', 'SERVER_NAME'], array_keys($kept));
    }

    #[Test]
    public function dropsEnvironmentKeysEvenIfWhitelisted(): void
    {
        $server = ['SERVER_SECRET' => 'from .env', 'SERVER_PORT' => '8000'];

        $kept = (new ServerFilter(['SERVER_SECRET']))->filter($server);

        self::assertSame(['SERVER_PORT' => '8000'], $kept);
    }

    #[Test]
    public function readsEnvironmentKeysFromProcess(): void
    {
        $_ENV['SERVER_FROM_DOTENV'] = 'x';

        try {
            $kept = ServerFilter::fromEnvironment()->filter(['SERVER_FROM_DOTENV' => 'x', 'SERVER_PORT' => '1']);
        } finally {
            unset($_ENV['SERVER_FROM_DOTENV']);
        }

        self::assertSame(['SERVER_PORT' => '1'], $kept);
    }
}
