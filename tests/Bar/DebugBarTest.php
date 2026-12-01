<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Bar;

use flight\Engine;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Juksgraphic\FlightDebug\Bar\BarInjector;
use Juksgraphic\FlightDebug\Bar\DebugBar;
use Juksgraphic\FlightDebug\Bar\Eligibility;
use Juksgraphic\FlightDebug\Bar\IssueCollector;
use Juksgraphic\FlightDebug\Bar\SnapshotBuilder;
use Juksgraphic\FlightDebug\Bar\ValueRenderer;
use Juksgraphic\FlightDebug\Database\PlaceholderMapper;
use Juksgraphic\FlightDebug\Database\QueryAnalyzer;
use Juksgraphic\FlightDebug\Database\QueryFormatter;
use Juksgraphic\FlightDebug\Database\QueryLogReader;
use Juksgraphic\FlightDebug\Database\SqlHighlighter;
use Juksgraphic\FlightDebug\DebugConfig;
use Juksgraphic\FlightDebug\Http\RequestReader;
use Juksgraphic\FlightDebug\Http\ServerFilter;
use Juksgraphic\FlightDebug\Redactor;
use Juksgraphic\FlightDebug\Tracy\TemplateRenderer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DebugBarTest extends TestCase
{
    private const string PAGE = '<!doctype html><html><body><h1>Users</h1></body></html>';

    /** @var array<string, mixed> */
    private array $server;

    private Engine $app;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/users?token=secret-token', 'SCRIPT_NAME' => '/index.php', 'REQUEST_TIME_FLOAT' => microtime(true)];

        $capsule = new Capsule();
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->connection = $capsule->getConnection();
        $this->app = new Engine();
        $this->app->set('config', ['database' => ['password' => 'db-secret']]);
        $this->app->set('csp_nonce', 'nonce123');
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
    }

    #[Test]
    public function injectsBarIntoHtmlPages(): void
    {
        $bar = $this->bar();
        $this->connection->select('select ? as password, ? as name', ['p', '</script><script>alert(1)</script>']);

        $html = $bar->handle(self::PAGE);

        self::assertStringContainsString(Eligibility::MARKER, $html);
        self::assertStringContainsString('x-data="jgDebugBar"', $html);
        self::assertStringContainsString('<style nonce="nonce123">', $html);
        self::assertStringContainsString('<script nonce="nonce123">', $html);
        self::assertStringEndsWith('</body></html>', $html);
        self::assertStringNotContainsString('secret-token', $html);
        self::assertStringNotContainsString('db-secret', $html);
        self::assertSame(0, substr_count($html, '</script><script>alert(1)'), 'JSON must not close its script tag');
    }

    #[Test]
    public function embedsValidJsonSnapshot(): void
    {
        $bar = $this->bar(); // enables the query log, like the provider at boot
        $this->connection->select('select 1');

        $html = $bar->handle(self::PAGE);
        preg_match('#<script type="application/json" class="jg-data">(.*?)</script>#s', $html, $match);
        $data = json_decode($match[1] ?? '', true);

        self::assertIsArray($data);
        self::assertSame('GET', $data['summary']['method']);
        self::assertSame('/users?token=' . Redactor::MASK, $data['summary']['path']);
        self::assertSame(1, $data['queries']['count']);
        self::assertSame([], $data['unavailable']);
    }

    #[Test]
    public function leavesJsonResponsesIntact(): void
    {
        $this->app->response()->header('Content-Type', 'application/json');
        $json = '{"body":"</body>"}';

        self::assertSame($json, $this->bar()->handle($json));
    }

    #[Test]
    public function sendsSummaryHeaderForHtmxFragments(): void
    {
        $_SERVER['HTTP_HX_REQUEST'] = 'true';
        $fragment = '<tr><td>row</td></tr>';

        $result = $this->bar()->handle($fragment);
        $header = $this->app->response()->getHeaders()[DebugBar::HEADER] ?? null;
        $summary = json_decode((string) $header, true);

        self::assertSame($fragment, $result);
        self::assertSame('GET', $summary['method']);
        self::assertSame(200, $summary['status']);
        self::assertStringNotContainsString('secret-token', (string) $header);
    }

    /**
     * Bar wired like the provider does.
     *
     * @return DebugBar
     */
    private function bar(): DebugBar
    {
        $redactor = new Redactor((new DebugConfig())->sensitiveKeys());
        $queries = new QueryLogReader($this->connection);
        $queries->enable();
        $formatter = new QueryFormatter($this->connection, $redactor, new PlaceholderMapper());

        return new DebugBar(
            $this->app,
            new Eligibility(),
            new BarInjector(),
            new SnapshotBuilder(
                $this->app,
                $queries,
                new QueryAnalyzer(100.0),
                $formatter,
                new SqlHighlighter(),
                new RequestReader($this->app, $redactor, new ServerFilter([])),
                $redactor,
                new ValueRenderer(),
                new IssueCollector(),
            ),
            new TemplateRenderer(),
        );
    }
}
