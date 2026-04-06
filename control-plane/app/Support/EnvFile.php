<?php

namespace App\Support;

use RuntimeException;

final class EnvFile
{
    /**
     * Update (or add) one or more keys in the Laravel .env file.
     *
     * This is intentionally conservative:
     * - Uses an exclusive lock
     * - Rewrites only the targeted KEY= lines
     * - Preserves other lines (comments, blank lines) as-is
     *
     * @param array<string, string|null> $updates
     */
    public static function update(array $updates): void
    {
        $path = base_path('.env');
        $fh = @fopen($path, 'c+');
        if ($fh === false) {
            throw new RuntimeException('Unable to open .env for writing.');
        }

        try {
            if (! flock($fh, LOCK_EX)) {
                throw new RuntimeException('Unable to lock .env for writing.');
            }

            $raw = stream_get_contents($fh);
            if ($raw === false) {
                throw new RuntimeException('Unable to read .env.');
            }

            $lines = preg_split("/\\r\\n|\\n|\\r/", $raw);
            if (! is_array($lines)) {
                $lines = [];
            }

            $seen = [];
            foreach ($lines as $i => $line) {
                foreach ($updates as $key => $value) {
                    if (! self::isEnvKeyLine($line, $key)) {
                        continue;
                    }

                    $lines[$i] = $value === null
                        ? $key.'='
                        : $key.'='.self::formatEnvValue($value);
                    $seen[$key] = true;
                }
            }

            // Append missing keys (keep file ending stable).
            foreach ($updates as $key => $value) {
                if (($seen[$key] ?? false) === true) {
                    continue;
                }

                $lines[] = $value === null
                    ? $key.'='
                    : $key.'='.self::formatEnvValue($value);
            }

            $out = implode("\n", $lines);
            if ($out !== '' && ! str_ends_with($out, "\n")) {
                $out .= "\n";
            }

            ftruncate($fh, 0);
            rewind($fh);
            if (fwrite($fh, $out) === false) {
                throw new RuntimeException('Unable to write .env.');
            }
            fflush($fh);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private static function isEnvKeyLine(string $line, string $key): bool
    {
        // Ignore commented lines.
        $trimmed = ltrim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            return false;
        }

        return str_starts_with($line, $key.'=');
    }

    private static function formatEnvValue(string $value): string
    {
        // Keep it readable; quote when likely to be misparsed.
        if ($value === '') {
            return '""';
        }

        if (preg_match('/\\s|#|=|\"|\\' . "'" . '/', $value) !== 1) {
            return $value;
        }

        $escaped = str_replace('"', '\\"', $value);

        return '"'.$escaped.'"';
    }
}

