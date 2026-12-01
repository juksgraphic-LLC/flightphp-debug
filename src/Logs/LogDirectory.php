<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Logs;

/**
 * Whitelisted access to the Tracy log directory.
 *
 * Only Tracy level files and exception pages are exposed.
 * A file name from a request is never concatenated to a path:
 * it must match the whitelist and exist in the directory.
 */
final class LogDirectory
{
    /** Tracy levels, in display order. */
    public const array LEVELS = ['critical', 'exception', 'error', 'warning', 'info', 'debug'];

    /** exception--2026-12-01--10-42--{hash}.html and its --tracy sibling. */
    private const string EXCEPTION_FILE = '/^(critical|exception|error|warning|info|debug)--(\d{4}-\d{2}-\d{2})--(\d{2})-(\d{2})--([0-9a-f]{10})(--tracy)?\.html$/';

    /**
     * Build the directory access.
     *
     * @param string $path Tracy log directory
     */
    public function __construct(private readonly string $path)
    {
    }

    /**
     * Existing level log files.
     *
     * @return array<string, string> Level => absolute path
     */
    public function levelFiles(): array
    {
        $files = [];

        foreach (self::LEVELS as $level) {
            $file = $this->path . DIRECTORY_SEPARATOR . $level . '.log';
            if (is_file($file)) {
                $files[$level] = $file;
            }
        }

        return $files;
    }

    /**
     * Logged exceptions, newest first.
     *
     * One item per exception: the main page and,
     * when present, Tracy's full BlueScreen.
     *
     * @return list<array{hash: string, level: string, time: string, name: string, tracyName: string|null, size: int}>
     */
    public function exceptions(): array
    {
        $items = [];

        foreach ($this->names() as $name) {
            if (preg_match(self::EXCEPTION_FILE, $name, $m) !== 1) {
                continue;
            }

            [, $level, $date, $hour, $minute, $hash] = $m;
            $isTracy = ($m[6] ?? '') !== '';
            $items[$hash] ??= ['hash' => $hash, 'level' => $level, 'time' => "{$date} {$hour}:{$minute}", 'name' => '', 'tracyName' => null, 'size' => 0];

            if ($isTracy) {
                $items[$hash]['tracyName'] = $name;
            } else {
                $items[$hash]['name'] = $name;
                $items[$hash]['size'] = (int) filesize($this->path . DIRECTORY_SEPARATOR . $name);
            }
        }

        // A Tracy file alone (written before the kit page existed) stands in for the page
        foreach ($items as &$item) {
            if ($item['name'] === '' && $item['tracyName'] !== null) {
                $item['name'] = $item['tracyName'];
                $item['tracyName'] = null;
            }
        }
        unset($item);

        usort($items, static fn (array $a, array $b): int => [$b['time'], $b['hash']] <=> [$a['time'], $a['hash']]);

        return array_values($items);
    }

    /**
     * Absolute path of a whitelisted exception file.
     *
     * @param string $name File name from a request
     * @return string|null Null when not allowed or missing
     */
    public function resolve(string $name): ?string
    {
        if ($name !== basename($name) || preg_match(self::EXCEPTION_FILE, $name) !== 1) {
            return null;
        }

        $file = $this->path . DIRECTORY_SEPARATOR . $name;

        return is_file($file) ? $file : null;
    }

    /**
     * Whether an exception file name is allowed.
     *
     * @param string $name File name
     * @return bool
     */
    public function isExceptionFile(string $name): bool
    {
        return $this->resolve($name) !== null;
    }

    /**
     * File names in the directory.
     *
     * @return list<string>
     */
    private function names(): array
    {
        $names = @scandir($this->path);

        return $names === false ? [] : array_values(array_diff($names, ['.', '..']));
    }
}
