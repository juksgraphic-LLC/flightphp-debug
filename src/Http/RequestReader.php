<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Http;

use flight\Engine;
use flight\net\Request;
use flight\net\Route;
use Juksgraphic\FlightDebug\Redactor;

/**
 * Builds redacted request sections, never collects.
 */
final class RequestReader
{
    /**
     * Build the reader.
     *
     * @param Engine       $app      Flight application
     * @param Redactor     $redactor Masks sensitive values
     * @param ServerFilter $filter   Filters $_SERVER
     */
    public function __construct(
        private readonly Engine $app,
        private readonly Redactor $redactor,
        private readonly ServerFilter $filter,
    ) {
    }

    /**
     * Short label: method and path.
     *
     * @return string
     */
    public function label(): string
    {
        $request = $this->request();
        $path = explode('?', $request->url, 2)[0];

        return $request->method . ' ' . ($path !== '' ? $path : '/');
    }

    /**
     * All sections, already redacted.
     *
     * @param array<array-key, mixed> $server Server variables, usually $_SERVER
     * @return array<string, array<array-key, mixed>>
     */
    public function sections(array $server): array
    {
        $request = $this->request();

        $headers = Request::getHeaders();
        if (isset($headers['Referer'])) {
            $headers['Referer'] = $this->redactUri($headers['Referer']);
        }

        $server = $this->filter->filter($server);
        foreach (['REQUEST_URI', 'QUERY_STRING'] as $key) {
            if (isset($server[$key]) && is_string($server[$key])) {
                $server[$key] = $this->redactUri($server[$key]);
            }
        }

        return [
            'Summary' => $this->summary($request),
            'Headers' => $this->redactor->redact($headers),
            'Query (GET)' => $this->redactor->redact($request->query->getData()),
            'Body (POST)' => $this->redactor->redact($request->data->getData()),
            'Files' => $this->files($request->files->getData()),
            'Cookies' => array_map(static fn (): string => Redactor::MASK, $request->cookies->getData()),
            'Server' => $this->redactor->redact($server),
        ];
    }

    /**
     * Mask sensitive query string values.
     *
     * Accepts a full URI or a bare query string.
     *
     * @param string $uri URI such as /reset?token=abc
     * @return string
     */
    public function redactUri(string $uri): string
    {
        $hasPath = str_contains($uri, '?') || str_starts_with($uri, '/') || ! str_contains($uri, '=');
        [$path, $query] = $hasPath ? array_pad(explode('?', $uri, 2), 2, null) : ['', $uri];

        if ($query === null || $query === '') {
            return $uri;
        }

        $pairs = [];
        foreach (explode('&', $query) as $pair) {
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, null);
            $masked = $this->redactor->isSensitive(urldecode($name)) && $value !== null;
            $pairs[] = $masked ? $name . '=' . Redactor::MASK : $pair;
        }

        return ($hasPath ? $path . '?' : '') . implode('&', $pairs);
    }

    /**
     * Method, URL, route and HTMX context.
     *
     * @param Request $request Current request
     * @return array<string, mixed>
     */
    private function summary(Request $request): array
    {
        $route = $this->app->router()->executedRoute;

        return [
            'Method' => $request->method,
            'URL' => $this->redactUri($request->url),
            'IP' => $request->ip,
            'Route' => $route instanceof Route ? $this->describeRoute($route) : 'none',
            'Route params' => $route instanceof Route ? $this->redactor->redact($route->params) : [],
            'AJAX' => $request->ajax,
            'HTMX' => $this->htmxMode(Request::getHeaders()),
        ];
    }

    /**
     * Route pattern, alias and methods.
     *
     * @param Route $route Executed route
     * @return string
     */
    private function describeRoute(Route $route): string
    {
        $alias = $route->alias !== '' ? ' (' . $route->alias . ')' : '';
        // Flight adds HEAD and OPTIONS to GET routes: noise
        $methods = array_values(array_diff($route->methods, ['HEAD', 'OPTIONS'])) ?: $route->methods;

        return implode('|', $methods) . ' ' . $route->pattern . $alias;
    }

    /**
     * Describe the HTMX request kind.
     *
     * @param array<string, string> $headers Request headers
     * @return string
     */
    private function htmxMode(array $headers): string
    {
        return match (true) {
            ($headers['Hx-Boosted'] ?? '') === 'true' => 'boosted navigation',
            ($headers['Hx-Request'] ?? '') === 'true' => 'partial request, target: ' . ($headers['Hx-Target'] ?? 'none'),
            default => 'no',
        };
    }

    /**
     * Uploaded files without temporary paths.
     *
     * @param array<string, mixed> $files Raw $_FILES data
     * @return array<string, mixed>
     */
    private function files(array $files): array
    {
        $safe = [];

        foreach ($files as $field => $file) {
            if (! is_array($file)) {
                continue;
            }

            $safe[$field] = $this->redactor->redact(array_intersect_key($file, array_flip(['name', 'type', 'size', 'error'])));
        }

        return $safe;
    }

    /**
     * Current Flight request.
     *
     * @return Request
     */
    private function request(): Request
    {
        return $this->app->request();
    }
}
