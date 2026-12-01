<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Exception;

use ErrorException;
use flight\Engine;
use flight\net\Route;
use Juksgraphic\FlightDebug\Http\RequestReader;
use Juksgraphic\FlightDebug\Redactor;
use Throwable;
use Tracy\BlueScreen;
use Tracy\Debugger;
use Tracy\Helpers;

/**
 * Prepares exception data for the page.
 *
 * Reads the exception and the current request only.
 * Request values go through the Redactor.
 */
final class ExceptionPresenter
{
    /** App frames with a source excerpt. */
    private const int SOURCE_FRAMES = 10;

    /**
     * Build the presenter.
     *
     * @param Redactor      $redactor Masks sensitive values
     * @param RequestReader $request  Redacts URIs
     * @param Engine        $app      Flight application
     * @param string|null   $basePath Prefix stripped from paths
     */
    public function __construct(
        private readonly Redactor $redactor,
        private readonly RequestReader $request,
        private readonly Engine $app,
        private readonly ?string $basePath = null,
    ) {
    }

    /**
     * Exception chain, request and meta.
     *
     * @param Throwable $exception Exception to present
     * @return array<string, mixed>
     */
    public function present(Throwable $exception): array
    {
        $chain = array_map($this->exception(...), Helpers::getExceptionChain($exception));

        return [
            'exceptions' => $chain,
            'request' => $this->request(),
            'meta' => [
                'time' => date('Y-m-d H:i:s'),
                'php' => PHP_VERSION,
                'tracy' => Debugger::Version,
            ],
        ];
    }

    /**
     * One exception of the chain.
     *
     * @param Throwable $exception Exception to describe
     * @return array<string, mixed>
     */
    private function exception(Throwable $exception): array
    {
        $class = $exception::class;
        $severity = $exception instanceof ErrorException ? Helpers::errorTypeToString($exception->getSeverity()) : null;

        return [
            'class' => $class,
            'shortClass' => $severity ?? substr((string) strrchr('\\' . $class, '\\'), 1),
            'message' => $exception->getMessage(),
            'code' => $exception->getCode(),
            'location' => $this->relative($exception->getFile()) . ':' . $exception->getLine(),
            'editor' => $this->editorUri($exception->getFile(), $exception->getLine()),
            'source' => $this->source($exception->getFile(), $exception->getLine()),
            'frames' => $this->frames($exception),
        ];
    }

    /**
     * Stack frames, vendor ones flagged.
     *
     * @param Throwable $exception Exception to read
     * @return list<array<string, mixed>>
     */
    private function frames(Throwable $exception): array
    {
        $frames = [];
        $withSource = 0;

        foreach ($exception->getTrace() as $frame) {
            $file = (string) ($frame['file'] ?? '');
            $line = (int) ($frame['line'] ?? 0);
            $vendor = $file === '' || $this->isVendor($file);
            $source = null;

            if (!$vendor && $withSource < self::SOURCE_FRAMES) {
                $source = $this->source($file, $line);
                $withSource++;
            }

            $frames[] = [
                'call' => ($frame['class'] ?? '') . ($frame['type'] ?? '') . ($frame['function'] ?? '') . '()',
                'location' => $file !== '' ? $this->relative($file) . ':' . $line : 'internal function',
                'editor' => $file !== '' ? $this->editorUri($file, $line) : null,
                'vendor' => $vendor,
                'source' => $source,
            ];
        }

        return $frames;
    }

    /**
     * HTTP or CLI context, redacted.
     *
     * @return array<string, mixed>
     */
    private function request(): array
    {
        if (PHP_SAPI === 'cli') {
            $argv = array_map($this->redactArgument(...), (array) ($_SERVER['argv'] ?? []));

            return ['type' => 'cli', 'command' => implode(' ', $argv)];
        }

        $route = null;
        try {
            $executed = $this->app->router()->executedRoute;
            $route = $executed instanceof Route ? $executed->pattern : null;
        } catch (Throwable) {
            // Router unavailable: no route shown
        }

        return [
            'type' => 'http',
            'method' => (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
            'url' => $this->request->redactUri((string) ($_SERVER['REQUEST_URI'] ?? '')),
            'host' => (string) ($_SERVER['HTTP_HOST'] ?? ''),
            'route' => $route,
            'htmx' => isset($_SERVER['HTTP_HX_REQUEST']),
        ];
    }

    /**
     * Mask "--password=x" style arguments.
     *
     * @param mixed $argument CLI argument
     * @return string
     */
    private function redactArgument(mixed $argument): string
    {
        $argument = (string) $argument;

        if (preg_match('/^(--?[\w.-]+)=/', $argument, $match) === 1 && $this->redactor->isSensitive(ltrim($match[1], '-'))) {
            return $match[1] . '=' . Redactor::MASK;
        }

        return $argument;
    }

    /**
     * Highlighted source around a line.
     *
     * @param string $file File path
     * @param int    $line Line number
     * @return string|null Escaped HTML from Tracy
     */
    private function source(string $file, int $line): ?string
    {
        if ($file === '' || $line < 1 || !is_file($file)) {
            return null;
        }

        try {
            return BlueScreen::highlightFile($file, $line);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Whether a file belongs to dependencies.
     *
     * @param string $file File path
     * @return bool
     */
    private function isVendor(string $file): bool
    {
        return str_contains(strtr($file, '\\', '/'), '/vendor/');
    }

    /**
     * Path relative to the project.
     *
     * @param string $file Absolute file path
     * @return string
     */
    private function relative(string $file): string
    {
        $base = $this->basePath !== null ? rtrim($this->basePath, '/\\') . DIRECTORY_SEPARATOR : null;

        return $base !== null && str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }

    /**
     * Tracy editor link, if configured.
     *
     * @param string $file File path
     * @param int    $line Line number
     * @return string|null
     */
    private function editorUri(string $file, int $line): ?string
    {
        try {
            return Helpers::editorUri($file, $line > 0 ? $line : null);
        } catch (Throwable) {
            return null;
        }
    }
}
