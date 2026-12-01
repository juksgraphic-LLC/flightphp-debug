<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug;

use Closure;

/**
 * Debug package options.
 */
final readonly class DebugConfig
{
    /** Keys masked by default. */
    public const array DEFAULT_SENSITIVE_KEYS = [
        'password', 'passwd', 'pass', 'pwd', 'secret', 'token', '_token',
        'api_key', 'apikey', 'access_token', 'refresh_token', 'private_key',
        'client_secret', 'csrf', 'authorization', 'creditcard', 'cc', 'pin',
        'cookie', 'x_api_key',
    ];

    /** Tracy-extensions panel ids replaced by ours. */
    public const string TRACY_DATABASE_PANEL_ID = 'flight\debug\tracy\DatabaseExtension';
    public const string TRACY_REQUEST_PANEL_ID = 'flight\debug\tracy\RequestExtension';
    public const string TRACY_FLIGHT_PANEL_ID = 'flight\debug\tracy\FlightPanelExtension';
    public const string TRACY_RESPONSE_PANEL_ID = 'flight\debug\tracy\ResponseExtension';

    /** Cookie set by the bar to show Tracy's bar. */
    public const string NATIVE_BAR_COOKIE = 'jg_debug_tracy';

    /**
     * Build the configuration.
     *
     * @param float    $slowQueryMs        Slow query threshold in milliseconds
     * @param int      $maxValueLength     Longer bound values are truncated
     * @param string[] $extraSensitiveKeys Keys masked besides the defaults
     * @param string   $databasePanelId    Tracy slot for SQL panel
     * @param string   $requestPanelId     Tracy slot for Request panel
     * @param string   $flightPanelId      Tracy slot for Flight panel
     * @param string   $responsePanelId    Tracy slot for Response panel
     * @param bool     $injectBar          Inject the Alpine debug bar
     * @param string|null $basePath        Prefix stripped from file paths
     * @param string   $cspNonceKey        Flight var holding the CSP nonce
     * @param bool     $exceptionPage      Kit page on screen and in logs
     * @param (Closure(\Throwable): string)|null $errorPage Production 500 page HTML
     */
    public function __construct(
        public float $slowQueryMs = 100.0,
        public int $maxValueLength = 100,
        public array $extraSensitiveKeys = [],
        public string $databasePanelId = self::TRACY_DATABASE_PANEL_ID,
        public string $requestPanelId = self::TRACY_REQUEST_PANEL_ID,
        public string $flightPanelId = self::TRACY_FLIGHT_PANEL_ID,
        public string $responsePanelId = self::TRACY_RESPONSE_PANEL_ID,
        public bool $injectBar = true,
        public ?string $basePath = null,
        public string $cspNonceKey = 'csp_nonce',
        public bool $exceptionPage = true,
        public ?Closure $errorPage = null,
    ) {
    }

    /**
     * Merged, lowercased sensitive keys.
     *
     * @return string[]
     */
    public function sensitiveKeys(): array
    {
        $keys = array_map(
            static fn (string $key): string => strtolower(trim($key)),
            [...self::DEFAULT_SENSITIVE_KEYS, ...$this->extraSensitiveKeys],
        );

        return array_values(array_unique(array_filter($keys, static fn (string $key): bool => $key !== '')));
    }
}
