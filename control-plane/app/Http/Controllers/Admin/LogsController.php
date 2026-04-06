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
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        return view('admin.logs', [
            'title'   => 'Logs',
            'sources' => $sources,
            'source'  => $source,
            'lines'   => $lines,
            'content' => $content,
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
}

