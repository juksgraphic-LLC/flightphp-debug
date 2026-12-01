<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Http;

/**
 * Keeps request-related $_SERVER keys only.
 *
 * Environment variables are never kept: Dotenv
 * copies .env secrets into $_SERVER.
 */
final class ServerFilter
{
    /** Allowed key prefixes (HTTP_* shown as headers). */
    private const array PREFIXES = [
        'REQUEST_', 'SERVER_', 'REMOTE_', 'SCRIPT_', 'CONTENT_', 'DOCUMENT_',
        'QUERY_STRING', 'PATH_INFO', 'ORIG_PATH_INFO', 'PHP_SELF', 'HTTPS', 'GATEWAY_INTERFACE',
    ];

    /** @var array<string, true> */
    private array $envKeys;

    /**
     * Build the filter.
     *
     * @param string[] $envKeys Keys coming from the environment
     */
    public function __construct(array $envKeys)
    {
        $this->envKeys = array_fill_keys($envKeys, true);
    }

    /**
     * Build from the current process.
     *
     * @return self
     */
    public static function fromEnvironment(): self
    {
        $env = getenv();

        return new self([...array_keys($_ENV), ...array_keys(is_array($env) ? $env : [])]);
    }

    /**
     * Filter server variables.
     *
     * @param array<array-key, mixed> $server Usually $_SERVER
     * @return array<string, mixed>
     */
    public function filter(array $server): array
    {
        $kept = [];

        foreach ($server as $key => $value) {
            if (is_string($key) && $this->isAllowed($key)) {
                $kept[$key] = $value;
            }
        }

        ksort($kept, SORT_NATURAL);

        return $kept;
    }

    /**
     * Whitelisted and not from environment.
     *
     * @param string $key Server variable name
     * @return bool
     */
    private function isAllowed(string $key): bool
    {
        if (isset($this->envKeys[$key])) {
            return false;
        }

        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
