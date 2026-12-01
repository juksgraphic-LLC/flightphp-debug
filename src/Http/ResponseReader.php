<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Http;

use flight\Engine;
use flight\net\Response;
use Juksgraphic\FlightDebug\Redactor;

/**
 * Builds the redacted response view.
 */
final class ResponseReader
{
    /** Body bytes shown, after formatting. */
    public const int BODY_LIMIT = 20000;

    public const string FORMAT_EMPTY = 'empty';
    public const string FORMAT_JSON = 'json';
    public const string FORMAT_HTML = 'html';
    public const string FORMAT_TEXT = 'text';

    /**
     * Build the reader.
     *
     * @param Engine   $app      Flight application
     * @param Redactor $redactor Masks sensitive values
     */
    public function __construct(
        private readonly Engine $app,
        private readonly Redactor $redactor,
    ) {
    }

    /**
     * HTTP status code.
     *
     * @return int
     */
    public function status(): int
    {
        return $this->app->response()->status();
    }

    /**
     * Reason phrase, e.g. "Not Found".
     *
     * @param int $status HTTP status code
     * @return string
     */
    public static function reason(int $status): string
    {
        return Response::$codes[$status] ?? '';
    }

    /**
     * Color group of a status.
     *
     * @param int $status HTTP status code
     * @return string ok, redirect, warning or danger
     */
    public static function statusClass(int $status): string
    {
        return match (true) {
            $status >= 500 => 'danger',
            $status >= 400 => 'warning',
            $status >= 300 => 'redirect',
            default => 'ok',
        };
    }

    /**
     * Response headers, redacted.
     *
     * @return array<array-key, mixed>
     */
    public function headers(): array
    {
        $headers = $this->rawHeaders();
        ksort($headers, SORT_NATURAL | SORT_FLAG_CASE);

        return $this->redactor->redact($headers);
    }

    /**
     * Body preview, redacted and truncated.
     *
     * @return array{format: string, type: string, size: int, text: string, truncated: bool}
     */
    public function body(): array
    {
        $body = $this->app->response()->getBody();
        $type = $this->contentType();
        $format = $this->format($type, $body);

        $text = match ($format) {
            self::FORMAT_JSON => $this->json($body),
            self::FORMAT_TEXT => $this->redactor->redactText($body),
            default => $body,
        };

        $truncated = strlen($text) > self::BODY_LIMIT;

        return [
            'format' => $format,
            'type' => $type,
            'size' => strlen($body),
            'text' => $truncated ? mb_strcut($text, 0, self::BODY_LIMIT, 'UTF-8') : $text,
            'truncated' => $truncated,
        ];
    }

    /**
     * Content-Type without parameters.
     *
     * @return string
     */
    private function contentType(): string
    {
        $headers = array_change_key_case($this->rawHeaders(), CASE_LOWER);
        $type = $headers['content-type'] ?? 'text/html';

        return strtolower(trim(explode(';', $type, 2)[0]));
    }

    /**
     * Flight headers plus raw header() calls.
     *
     * Unredacted: callers redact before display.
     *
     * @return array<string, string>
     */
    private function rawHeaders(): array
    {
        $headers = [];

        foreach (headers_list() as $line) {
            [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
            $headers[trim($name)] = trim($value);
        }

        foreach ($this->app->response()->getHeaders() as $name => $value) {
            $headers[(string) $name] = is_array($value) ? implode(', ', array_map(strval(...), $value)) : (string) $value;
        }

        return $headers;
    }

    /**
     * Display format for a body.
     *
     * @param string $type Content-Type without parameters
     * @param string $body Raw body
     * @return string
     */
    private function format(string $type, string $body): string
    {
        return match (true) {
            trim($body) === '' => self::FORMAT_EMPTY,
            str_contains($type, 'json') => self::FORMAT_JSON,
            str_contains($type, 'html') => self::FORMAT_HTML,
            default => self::FORMAT_TEXT,
        };
    }

    /**
     * Pretty, redacted JSON.
     *
     * @param string $body Raw JSON body
     * @return string
     */
    private function json(string $body): string
    {
        $data = json_decode($body, true);
        if (! is_array($data)) {
            return $this->redactor->redactText($body);
        }

        return (string) json_encode(
            $this->redactor->redact($data),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        );
    }
}
