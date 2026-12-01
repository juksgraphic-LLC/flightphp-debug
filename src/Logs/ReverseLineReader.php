<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Logs;

/**
 * Reads a file's last lines, newest first.
 *
 * Reads backwards in chunks: memory stays bounded
 * by the line limit, whatever the file size.
 */
final class ReverseLineReader
{
    private const int CHUNK = 65536;

    /**
     * Last non-empty lines of a file.
     *
     * @param string $file  File to read
     * @param int    $limit Maximum number of lines
     * @return array{lines: list<string>, truncated: bool}
     */
    public function read(string $file, int $limit): array
    {
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return ['lines' => [], 'truncated' => false];
        }

        try {
            return $this->collect($handle, $limit);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Walk the file from the end.
     *
     * @param resource $handle Open file
     * @param int      $limit  Maximum number of lines
     * @return array{lines: list<string>, truncated: bool}
     */
    private function collect($handle, int $limit): array
    {
        fseek($handle, 0, SEEK_END);
        $position = ftell($handle) ?: 0;
        $lines = [];
        $carry = '';

        while ($position > 0) {
            $size = min(self::CHUNK, $position);
            $position -= $size;
            fseek($handle, $position);
            $parts = explode("\n", fread($handle, $size) . $carry);
            $carry = array_shift($parts);

            for ($i = count($parts) - 1; $i >= 0; $i--) {
                if (trim($parts[$i]) === '') {
                    continue;
                }
                if (count($lines) === $limit) {
                    return ['lines' => $lines, 'truncated' => true];
                }
                $lines[] = rtrim($parts[$i], "\r");
            }
        }

        if (trim($carry) !== '') {
            if (count($lines) === $limit) {
                return ['lines' => $lines, 'truncated' => true];
            }
            $lines[] = rtrim($carry, "\r");
        }

        return ['lines' => $lines, 'truncated' => false];
    }
}
