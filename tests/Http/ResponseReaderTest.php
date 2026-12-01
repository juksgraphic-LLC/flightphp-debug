<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Http;

use flight\Engine;
use Juksgraphic\FlightDebug\DebugConfig;
use Juksgraphic\FlightDebug\Http\ResponseReader;
use Juksgraphic\FlightDebug\Redactor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ResponseReaderTest extends TestCase
{
    /**
     * Status codes and their color group.
     *
     * @return array<string, array{int, string}>
     */
    public static function statuses(): array
    {
        return [
            '200' => [200, 'ok'],
            '204' => [204, 'ok'],
            '302' => [302, 'redirect'],
            '404' => [404, 'warning'],
            '422' => [422, 'warning'],
            '500' => [500, 'danger'],
            '503' => [503, 'danger'],
        ];
    }

    #[Test]
    #[DataProvider('statuses')]
    public function groupsStatusCodesByColor(int $status, string $class): void
    {
        self::assertSame($class, ResponseReader::statusClass($status));
    }

    #[Test]
    public function givesTheReasonPhrase(): void
    {
        self::assertSame('Not Found', ResponseReader::reason(404));
        self::assertSame('', ResponseReader::reason(799));
    }

    #[Test]
    public function masksSensitiveHeaders(): void
    {
        $app = new Engine();
        $app->response()->header('Set-Cookie', 'session=abc')->header('X-Request-Id', 'r1');

        $headers = $this->reader($app)->headers();

        self::assertSame(Redactor::MASK, $headers['Set-Cookie']);
        self::assertSame('r1', $headers['X-Request-Id']);
    }

    #[Test]
    public function prettyPrintsAndRedactsJsonBodies(): void
    {
        $app = new Engine();
        $app->response()->header('Content-Type', 'application/json; charset=utf-8')
            ->write((string) json_encode(['user' => 'ana', 'access_token' => 'secret-value']));

        $body = $this->reader($app)->body();

        self::assertSame(ResponseReader::FORMAT_JSON, $body['format']);
        self::assertSame('application/json', $body['type']);
        self::assertStringContainsString("\n", $body['text'], 'Pretty printed');
        self::assertStringNotContainsString('secret-value', $body['text']);
        self::assertStringContainsString('ana', $body['text']);
    }

    #[Test]
    public function keepsHtmlAndTruncatesLongBodies(): void
    {
        $app = new Engine();
        $app->response()->write('<p>' . str_repeat('a', ResponseReader::BODY_LIMIT) . '</p>');

        $body = $this->reader($app)->body();

        self::assertSame(ResponseReader::FORMAT_HTML, $body['format']);
        self::assertTrue($body['truncated']);
        self::assertSame(ResponseReader::BODY_LIMIT, strlen($body['text']));
        self::assertSame(ResponseReader::BODY_LIMIT + 7, $body['size']);
    }

    #[Test]
    public function reportsAnEmptyBody(): void
    {
        self::assertSame(ResponseReader::FORMAT_EMPTY, $this->reader(new Engine())->body()['format']);
    }

    /**
     * Reader with default sensitive keys.
     *
     * @param Engine $app Flight application
     * @return ResponseReader
     */
    private function reader(Engine $app): ResponseReader
    {
        return new ResponseReader($app, new Redactor((new DebugConfig())->sensitiveKeys(), 100));
    }
}
