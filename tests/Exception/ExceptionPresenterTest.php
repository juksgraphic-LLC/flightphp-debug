<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Exception;

use ErrorException;
use flight\Engine;
use Juksgraphic\FlightDebug\DebugConfig;
use Juksgraphic\FlightDebug\Exception\ExceptionPresenter;
use Juksgraphic\FlightDebug\Http\RequestReader;
use Juksgraphic\FlightDebug\Http\ServerFilter;
use Juksgraphic\FlightDebug\Redactor;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ExceptionPresenterTest extends TestCase
{
    #[Test]
    public function describesTheWholeChain(): void
    {
        $data = $this->presenter()->present(new RuntimeException('Outer', 7, new LogicException('Inner')));

        self::assertCount(2, $data['exceptions']);
        self::assertSame('RuntimeException', $data['exceptions'][0]['shortClass']);
        self::assertSame(7, $data['exceptions'][0]['code']);
        self::assertSame('Inner', $data['exceptions'][1]['message']);
    }

    #[Test]
    public function usesRelativePathsAndSourceExcerpts(): void
    {
        $exception = new RuntimeException('Here');
        $main = $this->presenter()->present($exception)['exceptions'][0];

        self::assertSame('tests/Exception/ExceptionPresenterTest.php:' . $exception->getLine(), $main['location']);
        self::assertIsString($main['source']);
        self::assertStringContainsString('tracy-line-highlight', $main['source']);
    }

    #[Test]
    public function flagsVendorFrames(): void
    {
        $frames = $this->presenter()->present(new RuntimeException('x'))['exceptions'][0]['frames'];
        $vendor = array_filter($frames, static fn (array $frame): bool => $frame['vendor']);

        self::assertNotEmpty($vendor, 'PHPUnit frames live in vendor/');
        foreach ($vendor as $frame) {
            self::assertNull($frame['source']);
        }
    }

    #[Test]
    public function namesPhpErrorsBySeverity(): void
    {
        $main = $this->presenter()->present(new ErrorException('Undefined variable $x', 0, E_WARNING))['exceptions'][0];

        self::assertSame('Warning', $main['shortClass']);
        self::assertSame(ErrorException::class, $main['class']);
    }

    /**
     * Presenter rooted at the package.
     *
     * @return ExceptionPresenter
     */
    private function presenter(): ExceptionPresenter
    {
        $redactor = new Redactor((new DebugConfig())->sensitiveKeys());
        $app = new Engine();

        return new ExceptionPresenter($redactor, new RequestReader($app, $redactor, new ServerFilter([])), $app, dirname(__DIR__, 2));
    }
}
