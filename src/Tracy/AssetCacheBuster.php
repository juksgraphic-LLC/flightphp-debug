<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tracy;

use Tracy\Debugger;

/**
 * Busts Tracy's asset cache on changes.
 *
 * Tracy serves its bar JS/CSS, with our custom files, at
 * "{REQUEST_URI}?_tracy_bar=js&v={Tracy version}", cached
 * 10 days. Editing the theme or the htmx fix kept the old
 * bundle: old styles, and the bar vanished on hx-boost.
 * Tracy builds that URL from REQUEST_URI when it renders
 * the bar, at shutdown: a hash of the custom files is
 * added to REQUEST_URI just before. Register before
 * Debugger::enable() so this runs before Tracy's shutdown.
 */
final class AssetCacheBuster
{
    /** Query parameter carrying the hash. */
    public const string PARAM = '_jg_assets';

    private static bool $registered = false;

    /**
     * Register the shutdown function once.
     *
     * @return void
     */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        self::$registered = true;
        register_shutdown_function(self::apply(...));
    }

    /**
     * Version REQUEST_URI if Tracy's bar renders.
     *
     * @return void
     */
    public static function apply(): void
    {
        $uri = $_SERVER['REQUEST_URI'] ?? null;
        if (! Debugger::$showBar || ! is_string($uri)) {
            return;
        }

        $_SERVER['REQUEST_URI'] = self::withVersion($uri, self::version());
    }

    /**
     * Hash of Tracy version and custom files.
     *
     * @return string
     */
    public static function version(): string
    {
        $parts = [Debugger::Version];

        foreach ([...Debugger::$customCssFiles, ...Debugger::$customJsFiles] as $file) {
            $parts[] = $file . ':' . (is_file($file) ? (string) md5_file($file) : '');
        }

        return substr(md5(implode('|', $parts)), 0, 12);
    }

    /**
     * Append the version parameter once.
     *
     * @param string $uri     Request URI
     * @param string $version Asset hash
     * @return string
     */
    public static function withVersion(string $uri, string $version): string
    {
        if (preg_match('/[?&]' . self::PARAM . '=/', $uri) === 1) {
            return $uri;
        }

        return $uri . (str_contains($uri, '?') ? '&' : '?') . self::PARAM . '=' . rawurlencode($version);
    }
}
