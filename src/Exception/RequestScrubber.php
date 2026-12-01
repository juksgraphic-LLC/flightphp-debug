<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Exception;

use Closure;
use Juksgraphic\FlightDebug\Http\RequestReader;

/**
 * Masks URL query secrets while Tracy writes.
 *
 * Tracy hides sensitive keys, not values: REQUEST_URI,
 * QUERY_STRING and Referer keep "?token=…" in clear in the
 * BlueScreen and the log line. They are swapped with their
 * redacted version during the callback, then restored.
 */
final class RequestScrubber
{
    /** $_SERVER keys holding URLs or query strings. */
    private const array KEYS = ['REQUEST_URI', 'QUERY_STRING', 'HTTP_REFERER', 'REDIRECT_URL', 'REDIRECT_QUERY_STRING'];

    /**
     * Build the scrubber.
     *
     * @param RequestReader $reader Provides URI redaction
     */
    public function __construct(private readonly RequestReader $reader)
    {
    }

    /**
     * Run a callback with redacted URLs.
     *
     * @template T
     * @param Closure(): T $callback Code that renders or logs
     * @return T
     */
    public function run(Closure $callback): mixed
    {
        $saved = [];

        foreach (self::KEYS as $key) {
            if (isset($_SERVER[$key]) && is_string($_SERVER[$key])) {
                $saved[$key] = $_SERVER[$key];
                $_SERVER[$key] = $this->reader->redactUri($_SERVER[$key]);
            }
        }

        try {
            return $callback();
        } finally {
            foreach ($saved as $key => $value) {
                $_SERVER[$key] = $value;
            }
        }
    }
}
