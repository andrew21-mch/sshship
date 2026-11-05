<?php

namespace App\Services;

use App\Models\Server;
use App\Models\ServerSystemdWatch;
use App\Services\Executor\ExecutorClient;
use App\Support\LatestServerMetricQuery;

/**
 * Live Docker / PM2 / systemd snapshot via the executor, plus last-metric host processes.
 */
final class ServerRuntimeInspect
{
    public function __construct(
        private readonly ExecutorClient $executor,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function snapshot(Server $server, bool $liveAllowed): array
    {
        $latest = LatestServerMetricQuery::firstForServer($server->id);

        $host = [
            'recorded_at' => $latest?->recorded_at?->toIso8601String(),
            'top_processes' => is_array($latest?->top_processes) ? $latest->top_processes : [],
            'failed_services' => is_array($latest?->failed_services) ? $latest->failed_services : [],
        ];

        $watches = ServerSystemdWatch::query()
            ->where('server_id', $server->id)
            ->where('enabled', true)
            ->orderBy('unit')
            ->get()
            ->map(fn (ServerSystemdWatch $w) => [
                'id' => $w->id,
                'unit' => $w->unit,
                'last_state' => $w->last_state,
                'is_down' => (bool) $w->is_down,
                'last_alerted_at' => $w->last_alerted_at?->toIso8601String(),
                'updated_at' => $w->updated_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $payload = [
            'server_id' => $server->id,
            'live' => false,
            'skipped_live' => false,
            'skip_reason' => null,
            'host' => $host,
            'systemd_watches' => $watches,
            'docker' => ['installed' => false, 'items' => [], 'stats' => [], 'disk_summary' => []],
            'pm2' => ['installed' => false, 'items' => []],
        ];

        if (! $liveAllowed) {
            $payload['skip_reason'] = 'Live container/process inspect requires a plan with Docker monitoring.';

            return $payload;
        }

        if ($server->isLikelyUnreachable()) {
            $payload['skipped_live'] = true;
            $payload['skip_reason'] = 'Server looks unreachable (metrics collection failing). Showing last known host processes only.';

            return $payload;
        }

        $payload['live'] = true;
        $payload['docker'] = $this->inspectDocker($server);
        $payload['pm2'] = $this->inspectPm2($server);

        if ($watches !== []) {
            $states = $this->inspectSystemdStates($server, array_column($watches, 'unit'));
            $payload['systemd_watches'] = array_map(function (array $w) use ($states) {
                $live = $states[$w['unit']] ?? null;
                $w['live_state'] = $live;
                $w['healthy'] = $live === null ? ! $w['is_down'] : $live === 'active';

                return $w;
            }, $watches);
        }

        return $payload;
    }

    /**
     * @return array{ok: bool, installed: bool, logs: string, message?: string}
     */
    public function dockerLogs(
        Server $server,
        string $container,
        int $lines = 200,
        int $sinceMinutes = 0,
        string $filter = '',
    ): array {
        $lines = max(10, min(5000, $lines));
        $sinceMinutes = max(0, min(1440, $sinceMinutes));
        $filter = trim($filter);

        $sinceArg = $sinceMinutes > 0 ? ' --since '.escapeshellarg("{$sinceMinutes}m") : '';
        $pipe = $filter !== '' ? ' | grep -F -i '.escapeshellarg($filter).' || true' : '';

        $script = "set -euo pipefail\n".
            "if ! command -v docker >/dev/null 2>&1; then echo 'NO_DOCKER=1'; exit 0; fi\n".
            'docker logs'.$sinceArg.' --tail '.((int) $lines).' '.escapeshellarg($container)." 2>&1{$pipe}\n";

        $res = $this->executor->exec($server->executorSshPayload(), $script, 30);
        if (! ($res['ok'] ?? false)) {
            return [
                'ok' => false,
                'installed' => false,
                'logs' => '',
                'message' => (string) ($res['message'] ?? 'Executor error'),
            ];
        }

        $out = (string) ($res['output'] ?? '');
        if (str_contains($out, 'NO_DOCKER=1')) {
            return [
                'ok' => true,
                'installed' => false,
                'logs' => 'Docker not installed on server.',
            ];
        }

        return [
            'ok' => true,
            'installed' => true,
            'logs' => $out,
        ];
    }

    /**
     * @return array{ok: bool, installed: bool, logs: string, message?: string}
     */
    public function pm2Logs(Server $server, string $process, int $lines = 200, string $filter = ''): array
    {
        $lines = max(10, min(5000, $lines));
        $filter = trim($filter);
        $pipe = $filter !== '' ? ' | grep -F -i '.escapeshellarg($filter).' || true' : '';

        $script = "set -euo pipefail\n".
            "if ! command -v pm2 >/dev/null 2>&1; then echo 'NO_PM2=1'; exit 0; fi\n".
            'pm2 logs '.escapeshellarg($process).' --lines '.((int) $lines)." --nostream --raw 2>&1{$pipe}\n";

        $res = $this->executor->exec($server->executorSshPayload(), $script, 30);
        if (! ($res['ok'] ?? false)) {
            return [
                'ok' => false,
                'installed' => false,
                'logs' => '',
                'message' => (string) ($res['message'] ?? 'Executor error'),
            ];
        }

        $out = (string) ($res['output'] ?? '');
        if (str_contains($out, 'NO_PM2=1')) {
            return [
                'ok' => true,
                'installed' => false,
                'logs' => 'PM2 is not installed on this server.',
            ];
        }

        return [
            'ok' => true,
            'installed' => true,
            'logs' => $out,
        ];
    }

    /**
     * @return array{ok: bool, installed: bool, logs: string, message?: string}
     */
    public function journalLogs(
        Server $server,
        string $unit,
        int $lines = 200,
        int $sinceMinutes = 0,
        string $filter = '',
    ): array {
        $unit = ServerSystemdWatch::normalizeUnit($unit);
        if ($unit === '') {
            return [
                'ok' => false,
                'installed' => true,
                'logs' => '',
                'message' => 'Enter a valid systemd unit name.',
            ];
        }

        $lines = max(10, min(5000, $lines));
        $sinceMinutes = max(0, min(1440, $sinceMinutes));
        $filter = trim($filter);
        $sinceArg = $sinceMinutes > 0 ? ' --since '.escapeshellarg("{$sinceMinutes} minutes ago") : '';
        $pipe = $filter !== '' ? ' | grep -F -i '.escapeshellarg($filter).' || true' : '';

        $script = "set -euo pipefail\n".
            "if ! command -v journalctl >/dev/null 2>&1; then echo 'NO_JOURNAL=1'; exit 0; fi\n".
            'journalctl -u '.escapeshellarg($unit).' -n '.((int) $lines)." --no-pager -o short-iso{$sinceArg} 2>&1{$pipe}\n";

        $res = $this->executor->exec($server->executorSshPayload(), $script, 30);
        if (! ($res['ok'] ?? false)) {
            return [
                'ok' => false,
                'installed' => false,
                'logs' => '',
                'message' => (string) ($res['message'] ?? 'Executor error'),
            ];
        }

        $out = (string) ($res['output'] ?? '');
        if (str_contains($out, 'NO_JOURNAL=1')) {
            return [
                'ok' => true,
                'installed' => false,
                'logs' => 'journalctl is not available on this server.',
            ];
        }

        return [
            'ok' => true,
            'installed' => true,
            'logs' => $out,
        ];
    }

    /**
     * Parse Docker `ps -s` Size field, e.g. "1.2GB (virtual 2.5GB)".
     *
     * @return array{size_rw: ?string, size_virtual: ?string, size_rw_bytes: ?int, size_virtual_bytes: ?int}
     */
    public static function parseDockerSize(?string $size): array
    {
        $empty = [
            'size_rw' => null,
            'size_virtual' => null,
            'size_rw_bytes' => null,
            'size_virtual_bytes' => null,
        ];
        $size = trim((string) $size);
        if ($size === '') {
            return $empty;
        }

        if (preg_match('/^([0-9.]+[KMGT]?i?B)\s*\(virtual\s+([0-9.]+[KMGT]?i?B)\)$/i', $size, $m)) {
            return [
                'size_rw' => $m[1],
                'size_virtual' => $m[2],
                'size_rw_bytes' => self::dockerSizeToBytes($m[1]),
                'size_virtual_bytes' => self::dockerSizeToBytes($m[2]),
            ];
        }

        if (preg_match('/^([0-9.]+[KMGT]?i?B)$/i', $size, $m)) {
            $bytes = self::dockerSizeToBytes($m[1]);

            return [
                'size_rw' => $m[1],
                'size_virtual' => null,
                'size_rw_bytes' => $bytes,
                'size_virtual_bytes' => null,
            ];
        }

        return $empty;
    }

    public static function dockerSizeToBytes(string $human): ?int
    {
        $human = trim($human);
        if ($human === '' || ! preg_match('/^([0-9.]+)\s*([KMGT]?i?B)$/i', $human, $m)) {
            return null;
        }
        $n = (float) $m[1];
        $unit = strtoupper($m[2]);
        $mult = match ($unit) {
            'B' => 1,
            'KB', 'KIB' => 1024,
            'MB', 'MIB' => 1024 ** 2,
            'GB', 'GIB' => 1024 ** 3,
            'TB', 'TIB' => 1024 ** 4,
            default => null,
        };
        if ($mult === null) {
            return null;
        }

        return (int) round($n * $mult);
    }

    /**
     * @return array{installed: bool, items: list<array<string, mixed>>, stats: list<array<string, mixed>>, disk_summary: list<array<string, mixed>>}
     */
    private function inspectDocker(Server $server): array
    {
        $containers = ['installed' => false, 'items' => [], 'stats' => [], 'disk_summary' => []];

        // -s includes Size: writable layer + virtual (image) footprint.
        $script = <<<'BASH'
set -euo pipefail
if ! command -v docker >/dev/null 2>&1; then
  echo "NO_DOCKER=1"
  exit 0
fi
docker ps -a -s --no-trunc --format '{{json .}}'
BASH;

        $res = $this->executor->exec($server->executorSshPayload(), $script, 20);
        if (! ($res['ok'] ?? false)) {
            return $containers;
        }

        $lines = array_values(array_filter(array_map('trim', explode("\n", (string) ($res['output'] ?? '')))));
        if (in_array('NO_DOCKER=1', $lines, true)) {
            return $containers;
        }

        $containers['installed'] = true;
        foreach ($lines as $line) {
            $row = json_decode($line, true);
            if (! is_array($row)) {
                continue;
            }
            $name = $row['Names'] ?? null;
            if (is_string($name)) {
                $name = ltrim(explode(',', $name)[0], '/');
            }
            $parsed = self::parseDockerSize(isset($row['Size']) ? (string) $row['Size'] : null);
            $containers['items'][] = [
                'id' => $row['ID'] ?? null,
                'name' => $name,
                'image' => $row['Image'] ?? null,
                'status' => $row['Status'] ?? null,
                'state' => $row['State'] ?? null,
                'ports' => $row['Ports'] ?? null,
                'size_rw' => $parsed['size_rw'],
                'size_virtual' => $parsed['size_virtual'],
                'size_rw_bytes' => $parsed['size_rw_bytes'],
                'size_virtual_bytes' => $parsed['size_virtual_bytes'],
            ];
        }

        usort($containers['items'], static function (array $a, array $b): int {
            return ($b['size_rw_bytes'] ?? 0) <=> ($a['size_rw_bytes'] ?? 0);
        });

        $statsScript = <<<'BASH'
set -euo pipefail
if ! command -v docker >/dev/null 2>&1; then exit 0; fi
docker stats --no-stream --format '{{json .}}' || true
BASH;
        $statsRes = $this->executor->exec($server->executorSshPayload(), $statsScript, 12);
        if (($statsRes['ok'] ?? false)) {
            foreach (preg_split("/\r?\n/", trim((string) ($statsRes['output'] ?? ''))) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $row = json_decode($line, true);
                if (! is_array($row)) {
                    continue;
                }
                $containers['stats'][] = [
                    'name' => $row['Name'] ?? null,
                    'cpu' => $row['CPUPerc'] ?? null,
                    'mem' => $row['MemPerc'] ?? null,
                    'mem_usage' => $row['MemUsage'] ?? null,
                    'net_io' => $row['NetIO'] ?? null,
                    'block_io' => $row['BlockIO'] ?? null,
                ];
            }
        }

        $dfScript = <<<'BASH'
set -euo pipefail
if ! command -v docker >/dev/null 2>&1; then exit 0; fi
docker system df --format '{{json .}}' 2>/dev/null || true
BASH;
        $dfRes = $this->executor->exec($server->executorSshPayload(), $dfScript, 15);
        if (($dfRes['ok'] ?? false)) {
            foreach (preg_split("/\r?\n/", trim((string) ($dfRes['output'] ?? ''))) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $row = json_decode($line, true);
                if (! is_array($row) || empty($row['Type'])) {
                    continue;
                }
                $containers['disk_summary'][] = [
                    'type' => (string) $row['Type'],
                    'total' => isset($row['TotalCount']) ? (int) $row['TotalCount'] : null,
                    'active' => isset($row['Active']) ? (int) $row['Active'] : null,
                    'size' => isset($row['Size']) ? (string) $row['Size'] : null,
                    'reclaimable' => isset($row['Reclaimable']) ? (string) $row['Reclaimable'] : null,
                ];
            }
        }

        return $containers;
    }

    /**
     * @return array{installed: bool, items: list<array<string, mixed>>}
     */
    private function inspectPm2(Server $server): array
    {
        $out = ['installed' => false, 'items' => []];

        $script = <<<'BASH'
set -euo pipefail
if ! command -v pm2 >/dev/null 2>&1; then
  echo "NO_PM2=1"
  exit 0
fi
pm2 jlist 2>/dev/null || echo '[]'
BASH;

        $res = $this->executor->exec($server->executorSshPayload(), $script, 12);
        if (! ($res['ok'] ?? false)) {
            return $out;
        }

        $raw = trim((string) ($res['output'] ?? ''));
        if ($raw === 'NO_PM2=1' || str_contains($raw, 'NO_PM2=1')) {
            return $out;
        }

        $rows = json_decode($raw, true);
        if (! is_array($rows)) {
            $out['installed'] = true;

            return $out;
        }

        $out['installed'] = true;
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $env = is_array($row['pm2_env'] ?? null) ? $row['pm2_env'] : [];
            $monit = is_array($row['monit'] ?? null) ? $row['monit'] : [];
            $memBytes = isset($monit['memory']) && is_numeric($monit['memory']) ? (int) $monit['memory'] : null;
            $cpu = isset($monit['cpu']) && is_numeric($monit['cpu']) ? round((float) $monit['cpu'], 1) : null;

            $out['items'][] = [
                'id' => $row['pm_id'] ?? null,
                'name' => $row['name'] ?? null,
                'status' => $env['status'] ?? null,
                'mode' => $env['exec_mode'] ?? null,
                'cpu' => $cpu,
                'memory_bytes' => $memBytes,
                'memory' => $this->formatBytes($memBytes),
                'restarts' => $env['restart_time'] ?? ($env['unstable_restarts'] ?? null),
            ];
        }

        usort($out['items'], fn ($a, $b) => strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')));

        return $out;
    }

    /**
     * @param  list<string>  $units
     * @return array<string, string>
     */
    private function inspectSystemdStates(Server $server, array $units): array
    {
        $units = array_values(array_unique(array_filter($units)));
        if ($units === []) {
            return [];
        }

        $escaped = array_map(static fn (string $u) => escapeshellarg($u), $units);
        $list = implode(' ', $escaped);
        $script = <<<BASH
set -euo pipefail
if ! command -v systemctl >/dev/null 2>&1; then exit 0; fi
for u in {$list}; do
  state=\$(systemctl is-active "\$u" 2>/dev/null || true)
  [ -z "\$state" ] && state=unknown
  printf '%s=%s\\n' "\$u" "\$state"
done
BASH;

        $states = [];
        $res = $this->executor->exec($server->executorSshPayload(), $script, 20);
        if (! ($res['ok'] ?? false) || ! is_string($res['output'] ?? null)) {
            return $states;
        }

        foreach (preg_split("/\r?\n/", trim($res['output'])) as $line) {
            $line = trim((string) $line);
            if ($line === '' || ! str_contains($line, '=')) {
                continue;
            }
            [$unit, $state] = array_pad(explode('=', $line, 2), 2, 'unknown');
            $unit = trim((string) $unit);
            $state = strtolower(trim((string) $state));
            if ($unit !== '') {
                $states[$unit] = $state !== '' ? $state : 'unknown';
            }
        }

        return $states;
    }

    private function formatBytes(?int $bytes): ?string
    {
        if ($bytes === null || $bytes < 0) {
            return null;
        }
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1).' KB';
        }

        return round($bytes / 1048576, 1).' MB';
    }
}
