<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Http;

use flight\Engine;
use Juksgraphic\FlightDebug\DebugConfig;
use Juksgraphic\FlightDebug\Http\RequestReader;
use Juksgraphic\FlightDebug\Http\ServerFilter;
use Juksgraphic\FlightDebug\Redactor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RequestReaderTest extends TestCase
{
    /** @var array<string, array<array-key, mixed>> */
    private array $globals;

    protected function setUp(): void
    {
        $this->globals = ['server' => $_SERVER, 'get' => $_GET, 'post' => $_POST, 'cookie' => $_COOKIE, 'files' => $_FILES];

        $_SERVER = [
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/admin/login?redirect=/home&reset_token=abc123',
            'QUERY_STRING' => 'redirect=/home&reset_token=abc123',
            'SCRIPT_NAME' => '/index.php',
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_COOKIE' => 'PHPSESSID=sess-value',
            'HTTP_AUTHORIZATION' => 'Bearer bearer-value',
            'HTTP_HX_REQUEST' => 'true',
            'HTTP_HX_TARGET' => 'main-content',
            'HTTP_REFERER' => 'http://localhost/reset?token=ref-token',
            'JWT_SECRET' => 'jwt-value',
        ];
        $_GET = [];
        $_POST = ['email' => 'a@b.c', 'password' => 'post-password', 'profile' => ['api_key' => 'nested-key']];
        $_COOKIE = ['PHPSESSID' => 'sess-value'];
        $_FILES = ['avatar' => ['name' => 'me.png', 'type' => 'image/png', 'tmp_name' => '/tmp/phpXYZ', 'size' => 10, 'error' => 0]];
    }

    protected function tearDown(): void
    {
        [$_SERVER, $_GET, $_POST, $_COOKIE, $_FILES] = array_values($this->globals);
    }

    #[Test]
    public function neverExposesSecrets(): void
    {
        $html = json_encode($this->reader()->sections($_SERVER), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        foreach (['post-password', 'nested-key', 'sess-value', 'bearer-value', 'abc123', 'ref-token', 'jwt-value', '/tmp/phpXYZ'] as $secret) {
            self::assertStringNotContainsString($secret, (string) $html, $secret);
        }
    }

    #[Test]
    public function keepsUsefulContext(): void
    {
        $sections = $this->reader()->sections($_SERVER);

        self::assertSame('POST', $sections['Summary']['Method']);
        self::assertSame('/admin/login?redirect=/home&reset_token=' . Redactor::MASK, $sections['Summary']['URL']);
        self::assertSame('partial request, target: main-content', $sections['Summary']['HTMX']);
        self::assertSame('a@b.c', $sections['Body (POST)']['email']);
        self::assertSame(['PHPSESSID' => Redactor::MASK], $sections['Cookies']);
        self::assertSame(['name' => 'me.png', 'type' => 'image/png', 'size' => 10, 'error' => 0], $sections['Files']['avatar']);
        self::assertArrayNotHasKey('JWT_SECRET', $sections['Server']);
        self::assertSame('POST /admin/login', $this->reader()->label());
    }

    #[Test]
    public function redactsBareQueryStrings(): void
    {
        $reader = $this->reader();

        self::assertSame('a=1&token=' . Redactor::MASK, $reader->redactUri('a=1&token=xyz'));
        self::assertSame('/plain/path', $reader->redactUri('/plain/path'));
        self::assertSame('/p?flag', $reader->redactUri('/p?flag'));
    }

    /**
     * Reader over a fresh Flight app.
     *
     * @return RequestReader
     */
    private function reader(): RequestReader
    {
        return new RequestReader(
            new Engine(),
            new Redactor((new DebugConfig())->sensitiveKeys()),
            new ServerFilter(['JWT_SECRET']),
        );
    }
}
