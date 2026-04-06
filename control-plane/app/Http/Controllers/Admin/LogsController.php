<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\Process\Process;

class LogsController extends Controller
{
    public function index(Request $request)
    {
        $source = (string) $request->query('source', 'laravel');
        $lines  = (int) $request->query('lines', 200);
        if ($lines < 50) {
            $lines = 50;
        }
        if ($lines > 2000) {
            $lines = 2000;
        }

        $sources = [
            'laravel' => [
                'label' => 'Laravel (storage/logs/laravel.log)',
                'kind'  => 'file',
                'path'  => storage_path('logs/laravel.log'),
            ],
            'nginx_access' => [
                'label' => 'Nginx access (/var/log/nginx/access.log)',
                'kind'  => 'file',
                'path'  => '/var/log/nginx/access.log',
            ],
            'nginx_error' => [
                'label' => 'Nginx error (/var/log/nginx/error.log)',
                'kind'  => 'file',
                'path'  => '/var/log/nginx/error.log',
            ],
            'systemd_executor' => [
                'label' => 'systemd: sshship-executor',
                'kind'  => 'journal',
                'unit'  => 'sshship-executor',
            ],
            'systemd_queue' => [
                'label' => 'systemd: sshship-queue',
                'kind'  => 'journal',
                'unit'  => 'sshship-queue',
            ],
            'systemd_scheduler' => [
                'label' => 'systemd: sshship-scheduler',
                'kind'  => 'journal',
                'unit'  => 'sshship-scheduler',
            ],
        ];

        if (! array_key_exists($source, $sources)) {
            $source = 'laravel';
        }

        $selected = $sources[$source];
        $content  = '';
        /** @var array<int, array{ts?:string, level?:string, label?:string, message?:string, raw:string}> $entries */
        $entries  = [];
        /** @var array<string,int> $counts */
        $counts   = ['error' => 0, 'warn' => 0, 'info' => 0, 'debug' => 0, 'other' => 0];
        $error    = null;

        try {
            if ($selected['kind'] === 'file') {
                $path = (string) $selected['path'];
                if (! is_file($path)) {
                    throw new \RuntimeException("Log file not found: {$path}");
                }
                if (! is_readable($path)) {
                    throw new \RuntimeException("Log file is not readable by the app user: {$path}");
                }

                $content = $this->tailFile($path, 600_000);
            } elseif ($selected['kind'] === 'journal') {
                $unit = (string) $selected['unit'];
                $content = $this->journalUnit($unit, $lines);
            } else {
                throw new \RuntimeException('Unknown log source kind.');
            }

            $entries = $this->parseEntries($content, $source);
            foreach ($entries as $e) {
                $level = strtolower((string) ($e['level'] ?? ''));
                $bucket = match (true) {
                    in_array($level, ['error', 'critical', 'alert', 'emergency'], true) => 'error',
                    in_array($level, ['warning', 'warn'], true) => 'warn',
                    in_array($level, ['info', 'notice'], true) => 'info',
                    in_array($level, ['debug'], true) => 'debug',
                    default => 'other',
                };
                $counts[$bucket] = ($counts[$bucket] ?? 0) + 1;
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        return view('admin.logs', [
            'title'   => 'Logs',
            'sources' => $sources,
            'source'  => $source,
            'lines'   => $lines,
            'content' => $content,
            'entries' => $entries,
            'counts'  => $counts,
            'error'   => $error,
        ]);
    }

    private function tailFile(string $path, int $maxBytes): string
    {
        $size = @filesize($path);
        if (! is_int($size) || $size <= 0) {
            return '';
        }

        $readFrom = max(0, $size - $maxBytes);
        $fp = fopen($path, 'rb');
        if ($fp === false) {
            throw new \RuntimeException("Unable to open file: {$path}");
        }
        try {
            if ($readFrom > 0) {
                fseek($fp, $readFrom);
                // Discard partial line.
                fgets($fp);
            }
            $data = stream_get_contents($fp);
            if (! is_string($data)) {
                return '';
            }
            return $data;
        } finally {
            fclose($fp);
        }
    }

    private function journalUnit(string $unit, int $lines): string
    {
        $bin = trim((string) shell_exec('command -v journalctl 2>/dev/null'));
        if ($bin === '') {
            throw new \RuntimeException('journalctl is not available on this server.');
        }

        $p = new Process([$bin, '--no-pager', '--output=short-iso', '-u', $unit, '-n', (string) $lines]);
        $p->setTimeout(3);
        $p->run();

        if (! $p->isSuccessful()) {
            $hint = 'The web user may not have permission to read the system journal. '.
                'Fix by adding www-data to the systemd-journal group and restarting php-fpm.';
            throw new \RuntimeException(trim($p->getErrorOutput()) !== '' ? trim($p->getErrorOutput())."\n\n".$hint : $hint);
        }

        return $p->getOutput();
    }

    /**
     * @return array<int, array{ts?:string, level?:string, label?:string, message?:string, raw:string}>
     */
    private function parseEntries(string $content, string $source): array
    {
        $lines = preg_split("/\r\n|\n|\r/", $content) ?: [];
        $out = [];

        foreach ($lines as $line) {
            $raw = (string) $line;
            if (trim($raw) === '') {
                continue;
            }

            $e = ['raw' => $raw];

            if ($source === 'laravel') {
                // Example:
                // [2026-04-06 16:00:00] production.ERROR: Message {"ctx":1}
                if (preg_match('/^\[(?<ts>[^\]]+)\]\s+(?<env>[A-Za-z0-9_-]+)\.(?<level>[A-Z]+):\s+(?<msg>.*)$/', $raw, $m)) {
                    $e['ts'] = $m['ts'] ?? null;
                    $e['level'] = strtolower((string) ($m['level'] ?? ''));
                    $e['label'] = (string) ($m['env'] ?? '');
                    $e['message'] = (string) ($m['msg'] ?? '');
                }
            } elseif ($source === 'nginx_access') {
                // Very rough parser; keep raw as truth.
                // ip - - [ts] "METHOD path HTTP/x" status bytes "ref" "ua"
                if (preg_match('/^(?<ip>\S+)\s+\S+\s+\S+\s+\[(?<ts>[^\]]+)\]\s+"(?<method>[A-Z]+)\s+(?<path>\S+)/', $raw, $m)) {
                    $e['ts'] = (string) ($m['ts'] ?? '');
                    $e['level'] = 'info';
                    $e['label'] = (string) ($m['ip'] ?? '');
                    $e['message'] = (string) (($m['method'] ?? '').' '.($m['path'] ?? ''));
                }
            } elseif ($source === 'nginx_error') {
                // Example:
                // 2026/04/06 15:31:01 [error] ... message ...
                if (preg_match('/^(?<ts>\d{4}\/\d{2}\/\d{2}\s+\d{2}:\d{2}:\d{2})\s+\[(?<level>[a-z]+)\]\s+(?<msg>.*)$/', $raw, $m)) {
                    $e['ts'] = (string) ($m['ts'] ?? '');
                    $e['level'] = strtolower((string) ($m['level'] ?? ''));
                    $e['message'] = (string) ($m['msg'] ?? '');
                }
            } elseif (str_starts_with($source, 'systemd_')) {
                // journalctl --output=short-iso:
                // 2026-04-06T16:00:00+0200 host unit[pid]: msg
                if (preg_match('/^(?<ts>\d{4}-\d{2}-\d{2}T[0-9:\+\-]+)\s+(?<rest>.*)$/', $raw, $m)) {
                    $e['ts'] = (string) ($m['ts'] ?? '');
                    $e['level'] = 'info';
                    $e['message'] = (string) ($m['rest'] ?? '');
                }
            }

            $out[] = $e;
        }

        // Keep newest last in file tails; UI can reverse if desired.
        return $out;
    }
}

