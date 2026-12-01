<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Bar;

/**
 * Decides whether a response may receive the bar.
 */
final class Eligibility
{
    public const string MARKER = '<!-- jg-debug-bar -->';

    /** Response header opting a page out of the bar. */
    public const string SKIP_HEADER = 'X-JG-Debug-Skip';

    public const string SKIPPED = 'skipped';
    public const string HEAD = 'head';
    public const string HTMX_PARTIAL = 'htmx-partial';
    public const string AJAX = 'ajax';
    public const string STATUS = 'status';
    public const string NOT_HTML = 'not-html';
    public const string ATTACHMENT = 'attachment';
    public const string ENCODED = 'encoded';
    public const string ALREADY_INJECTED = 'already-injected';
    public const string NO_BODY_TAG = 'no-body-tag';

    /**
     * Why the bar cannot be injected.
     *
     * @param string                $method          Request method
     * @param array<string, mixed>  $requestHeaders  Request headers, any case
     * @param int                   $status          Response status code
     * @param array<string, mixed>  $responseHeaders Response headers, any case
     * @param string                $body            Response body
     * @return string|null Null when eligible
     */
    public function refusal(string $method, array $requestHeaders, int $status, array $responseHeaders, string $body): ?string
    {
        $request = $this->lowercase($requestHeaders);
        $response = $this->lowercase($responseHeaders);
        $encoding = strtolower($response['content-encoding'] ?? '');
        $htmxFragment = ($request['hx-request'] ?? '') === 'true'
            && ($request['hx-boosted'] ?? '') !== 'true'
            && ! $this->isPageSwap($request, $body);

        return match (true) {
            isset($response[strtolower(self::SKIP_HEADER)]) => self::SKIPPED,
            strtoupper($method) === 'HEAD' => self::HEAD,
            $htmxFragment => self::HTMX_PARTIAL,
            strtolower($request['x-requested-with'] ?? '') === 'xmlhttprequest' => self::AJAX,
            $status === 204 || ($status >= 300 && $status < 400) => self::STATUS,
            ! $this->isHtml($response['content-type'] ?? '') => self::NOT_HTML,
            str_contains(strtolower($response['content-disposition'] ?? ''), 'attachment') => self::ATTACHMENT,
            $encoding !== '' && $encoding !== 'identity' => self::ENCODED,
            str_contains($body, self::MARKER) => self::ALREADY_INJECTED,
            stripos($body, '</body>') === false => self::NO_BODY_TAG,
            default => null,
        };
    }

    /**
     * htmx request replacing the whole page.
     *
     * HX-Location navigations are not "boosted" but target
     * <body> (no id, so no HX-Target header) with a full document.
     *
     * @param array<string, string> $request Lowercased request headers
     * @param string                $body    Response body
     * @return bool
     */
    private function isPageSwap(array $request, string $body): bool
    {
        return ($request['hx-target'] ?? '') === '' && preg_match('/<html[\s>]/i', $body) === 1;
    }

    /**
     * Missing type means PHP default HTML.
     *
     * @param string $type Content-Type header value
     * @return bool
     */
    private function isHtml(string $type): bool
    {
        $type = strtolower(trim($type));

        return $type === '' || str_starts_with($type, 'text/html');
    }

    /**
     * Lowercase names, last value wins.
     *
     * @param array<string, mixed> $headers Raw headers
     * @return array<string, string>
     */
    private function lowercase(array $headers): array
    {
        $normalized = [];

        foreach ($headers as $name => $value) {
            $normalized[strtolower((string) $name)] = is_array($value) ? (string) end($value) : (string) $value;
        }

        return $normalized;
    }
}
