<?php

namespace App\Services;

use App\Models\LogAlertRule;
use App\Models\Server;
use App\Models\ServerAlertRule;
use App\Models\ServerSystemdWatch;
use App\Models\StatusPage;
use App\Models\StatusPageItem;
use App\Models\UptimeCheck;
use App\Services\Executor\ExecutorClient;

/**
 * Scan a server and suggest monitoring watches (host, uptime, Docker, PM2, systemd).
 */
class ServerMonitoringSetupService
{
    public function __construct(
        private readonly ExecutorClient $executor,
    ) {}

    /**
     * @return array{
     *   ok: bool,
     *   message?: string,
     *   discovered: array<string, mixed>,
     *   suggestions: list<array<string, mixed>>,
     *   status: array<string, mixed>
     * }
     */
    public function suggestions(Server $server, bool $canDockerMonitoring, bool $canAlerts): array
    {
        $discovered = [
            'docker' => ['installed' => false, 'items' => []],
            'pm2' => ['installed' => false, 'items' => []],
            'systemd' => ['installed' => false, 'items' => []],
        ];

        if ($canDockerMonitoring) {
            $discovered['docker'] = $this->scanDocker($server);
            $discovered['pm2'] = $this->scanPm2($server);
            $discovered['systemd'] = $this->scanSystemd($server);
        }

        $status = $this->statusSnapshot($server, $canAlerts, $canDockerMonitoring);
        $suggestions = [];

        if ($canAlerts) {
            $suggestions = array_merge($suggestions, $this->hostAlertSuggestions($server, $status));
        }

        $suggestions = array_merge($suggestions, $this->uptimeSuggestions($server, $status));

        if ($canDockerMonitoring) {
            $suggestions = array_merge(
                $suggestions,
                $this->dockerSuggestions($server, $discovered['docker'], $status),
                $this->pm2Suggestions($server, $discovered['pm2'], $status),
                $this->systemdWatchSuggestions($server, $discovered['systemd'], $status),
            );
        }

        return [
            'ok' => true,
            'discovered' => $discovered,
            'suggestions' => $suggestions,
            'status' => $status,
        ];
    }

    /**
     * @param  list<string>  $ids
     * @param  array<string, array<string, mixed>>  $payloadOverrides  keyed by suggestion id (e.g. uptime URL)
     * @return array{ok: bool, applied: list<array{id: string, message: string}>, skipped: list<array{id: string, message: string}>, message?: string}
     */
    public function apply(Server $server, array $ids, bool $canDockerMonitoring, bool $canAlerts, int $userId, array $payloadOverrides = []): array
    {
        $bundle = $this->suggestions($server, $canDockerMonitoring, $canAlerts);
        $byId = [];
        foreach ($bundle['suggestions'] as $suggestion) {
            $byId[(string) $suggestion['id']] = $suggestion;
        }

        $applied = [];
        $skipped = [];

        foreach ($ids as $id) {
            $id = (string) $id;
            $suggestion = $byId[$id] ?? null;
            if ($suggestion === null) {
                $skipped[] = ['id' => $id, 'message' => 'Suggestion no longer available.'];
                continue;
            }
            if (($suggestion['already_configured'] ?? false) === true) {
                $skipped[] = ['id' => $id, 'message' => 'Already configured.'];
                continue;
            }

            $override = is_array($payloadOverrides[$id] ?? null) ? $payloadOverrides[$id] : [];
            if ($override !== []) {
                $base = is_array($suggestion['payload'] ?? null) ? $suggestion['payload'] : [];
                $suggestion['payload'] = array_merge($base, $override);
            }

            try {
                $this->applyOne($server, $suggestion, $userId);
                $applied[] = ['id' => $id, 'message' => (string) ($suggestion['title'] ?? $id)];
            } catch (\Throwable $e) {
                $skipped[] = ['id' => $id, 'message' => $e->getMessage()];
            }
        }

        return [
            'ok' => true,
            'applied' => $applied,
            'skipped' => $skipped,
        ];
    }

    /** @param  array<string, mixed>  $suggestion */
    private function applyOne(Server $server, array $suggestion, int $userId): void
    {
        $action = (string) ($suggestion['action'] ?? '');
        $payload = is_array($suggestion['payload'] ?? null) ? $suggestion['payload'] : [];

        match ($action) {
            'ensure_host_alerts' => app(DefaultServerCriticalAlerts::class)->ensureFor($server),
            'create_uptime_http' => $this->createUptimeHttp($server, $userId, $payload),
            'create_log_alert' => $this->createLogAlert($server, $userId, $payload),
            'create_systemd_watch' => $this->createSystemdWatch($server, $payload),
            default => throw new \InvalidArgumentException('Unknown suggestion action.'),
        };
    }

    /** @param  array<string, mixed>  $payload */
    private function createUptimeHttp(Server $server, int $userId, array $payload): void
    {
        $url = trim((string) ($payload['url'] ?? ''));
        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException('Invalid health URL.');
        }

        $check = UptimeCheck::query()
            ->where('user_id', $userId)
            ->where('server_id', $server->id)
            ->where('type', UptimeCheck::TYPE_HTTP)
            ->where('url', $url)
            ->first();

        if (! $check) {
            $check = UptimeCheck::query()->create([
                'user_id' => $userId,
                'team_id' => $server->team_id,
                'server_id' => $server->id,
                'project_id' => $payload['project_id'] ?? null,
                'name' => (string) ($payload['name'] ?? ($server->name.' health')),
                'enabled' => true,
                'type' => UptimeCheck::TYPE_HTTP,
                'url' => $url,
                'expected_status' => (int) ($payload['expected_status'] ?? 200),
                'interval_seconds' => 60,
                'timeout_seconds' => 10,
                'failure_threshold' => 2,
                'recovery_threshold' => 2,
            ]);
        }

        $statusPageId = (int) ($payload['status_page_id'] ?? 0);
        if ($statusPageId > 0) {
            $this->attachCheckToStatusPage($server, $userId, $check, $statusPageId);
        }
    }

    private function attachCheckToStatusPage(Server $server, int $userId, UptimeCheck $check, int $statusPageId): void
    {
        $pageQuery = StatusPage::query()
            ->where('id', $statusPageId)
            ->where('user_id', $userId);
        if ($server->team_id) {
            $pageQuery->where(function ($q) use ($server) {
                $q->whereNull('team_id')->orWhere('team_id', $server->team_id);
            });
        }
        $page = $pageQuery->first();
        if (! $page) {
            throw new \InvalidArgumentException('Status page not found.');
        }

        $exists = StatusPageItem::query()
            ->where('status_page_id', $page->id)
            ->where('uptime_check_id', $check->id)
            ->exists();
        if ($exists) {
            return;
        }

        $sort = (int) StatusPageItem::query()
            ->where('status_page_id', $page->id)
            ->max('sort_order');

        StatusPageItem::query()->create([
            'status_page_id' => $page->id,
            'uptime_check_id' => $check->id,
            'sort_order' => $sort + 1,
        ]);
    }

    /** @param  array<string, mixed>  $payload */
    private function createLogAlert(Server $server, int $userId, array $payload): void
    {
        $source = (string) ($payload['source'] ?? '');
        $target = trim((string) ($payload['target'] ?? ''));
        $pattern = trim((string) ($payload['pattern'] ?? 'error|panic|OOM'));
        if (! in_array($source, ['docker', 'pm2'], true) || $target === '') {
            throw new \InvalidArgumentException('Invalid log alert target.');
        }

        $exists = LogAlertRule::query()
            ->where('server_id', $server->id)
            ->where('source', $source)
            ->where('target', $target)
            ->where('pattern', $pattern)
            ->exists();
        if ($exists) {
            return;
        }

        LogAlertRule::query()->create([
            'server_id' => $server->id,
            'user_id' => $userId,
            'source' => $source,
            'target' => $target,
            'pattern' => $pattern,
            'window_minutes' => 5,
            'threshold_count' => 1,
            'cooldown_minutes' => 30,
            'notify_email' => true,
            'notify_slack' => false,
            'notify_discord' => false,
            'enabled' => true,
        ]);
    }

    /** @param  array<string, mixed>  $payload */
    private function createSystemdWatch(Server $server, array $payload): void
    {
        $unit = ServerSystemdWatch::normalizeUnit((string) ($payload['unit'] ?? ''));
        if ($unit === '' || strlen($unit) > 200) {
            throw new \InvalidArgumentException('Invalid systemd unit.');
        }

        $exists = ServerSystemdWatch::query()
            ->where('server_id', $server->id)
            ->where('unit', $unit)
            ->exists();
        if ($exists) {
            return;
        }

        ServerSystemdWatch::query()->create([
            'server_id' => $server->id,
            'unit' => $unit,
            'enabled' => true,
            'is_down' => false,
        ]);
    }

    /**
     * @return array{installed: bool, items: list<array{name: string, state: ?string, status: ?string}>}
     */
    private function scanDocker(Server $server): array
    {
        $script = <<<'BASH'
set -euo pipefail
if ! command -v docker >/dev/null 2>&1; then
  echo "NO_DOCKER=1"
  exit 0
fi
docker ps -a --format '{{.Names}}|{{.State}}|{{.Status}}'
BASH;

        try {
            $res = $this->executor->exec($server->executorSshPayload(), $script, 15);
        } catch (\Throwable) {
            return ['installed' => false, 'items' => []];
        }

        if (! ($res['ok'] ?? false)) {
            return ['installed' => false, 'items' => []];
        }

        $out = trim((string) ($res['output'] ?? ''));
        if ($out === '' || str_contains($out, 'NO_DOCKER=1')) {
            return ['installed' => false, 'items' => []];
        }

        $items = [];
        foreach (preg_split("/\r?\n/", $out) ?: [] as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            [$name, $state, $status] = array_pad(explode('|', $line, 3), 3, '');
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }
            $items[] = [
                'name' => $name,
                'state' => $state !== '' ? $state : null,
                'status' => $status !== '' ? $status : null,
            ];
        }

        return ['installed' => true, 'items' => $items];
    }

    /**
     * @return array{installed: bool, items: list<array{name: string, status: ?string, restarts: mixed}>}
     */
    private function scanPm2(Server $server): array
    {
        $script = <<<'BASH'
set -euo pipefail
if ! command -v pm2 >/dev/null 2>&1; then
  echo "NO_PM2=1"
  exit 0
fi
pm2 jlist 2>/dev/null || echo '[]'
BASH;

        try {
            $res = $this->executor->exec($server->executorSshPayload(), $script, 15);
        } catch (\Throwable) {
            return ['installed' => false, 'items' => []];
        }

        if (! ($res['ok'] ?? false)) {
            return ['installed' => false, 'items' => []];
        }

        $out = trim((string) ($res['output'] ?? ''));
        if ($out === '' || str_contains($out, 'NO_PM2=1')) {
            return ['installed' => false, 'items' => []];
        }

        $rows = json_decode($out, true);
        if (! is_array($rows)) {
            return ['installed' => true, 'items' => []];
        }

        $items = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $env = is_array($row['pm2_env'] ?? null) ? $row['pm2_env'] : [];
            $items[] = [
                'name' => $name,
                'status' => isset($env['status']) ? (string) $env['status'] : null,
                'restarts' => $env['restart_time'] ?? ($env['unstable_restarts'] ?? null),
            ];
        }

        return ['installed' => true, 'items' => $items];
    }

    /**
     * @return array{installed: bool, items: list<array{unit: string, active: ?string, sub: ?string, desc: ?string}>}
     */
    private function scanSystemd(Server $server): array
    {
        $script = <<<'BASH'
set -euo pipefail
if ! command -v systemctl >/dev/null 2>&1; then
  echo "NO_SYSTEMD=1"
  exit 0
fi
systemctl list-units --type=service --all --no-pager --plain --no-legend
BASH;

        try {
            $res = $this->executor->exec($server->executorSshPayload(), $script, 15);
        } catch (\Throwable) {
            return ['installed' => false, 'items' => []];
        }

        if (! ($res['ok'] ?? false)) {
            return ['installed' => false, 'items' => []];
        }

        $out = trim((string) ($res['output'] ?? ''));
        if ($out === '' || str_contains($out, 'NO_SYSTEMD=1')) {
            return ['installed' => false, 'items' => []];
        }

        $items = [];
        foreach (preg_split("/\r?\n/", $out) ?: [] as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            $parts = preg_split('/\s+/', $line, 5);
            if (! is_array($parts) || count($parts) < 4) {
                continue;
            }
            $unit = (string) $parts[0];
            if ($unit === '' || ! str_ends_with($unit, '.service')) {
                continue;
            }
            if (! $this->isInterestingSystemdUnit($unit)) {
                continue;
            }
            $items[] = [
                'unit' => $unit,
                'active' => $parts[2] ?? null,
                'sub' => $parts[3] ?? null,
                'desc' => $parts[4] ?? null,
            ];
        }

        usort($items, function (array $a, array $b): int {
            $aActive = (($a['active'] ?? '') === 'active') ? 0 : 1;
            $bActive = (($b['active'] ?? '') === 'active') ? 0 : 1;
            if ($aActive !== $bActive) {
                return $aActive <=> $bActive;
            }

            return strcmp((string) $a['unit'], (string) $b['unit']);
        });

        return ['installed' => true, 'items' => array_slice($items, 0, 24)];
    }

    private function isInterestingSystemdUnit(string $unit): bool
    {
        $base = strtolower(preg_replace('/\.service$/i', '', $unit) ?? $unit);

        // Skip noisy / always-on system noise
        if (preg_match('/^(systemd-|dbus|getty@|user@|snapd|ufw|cron|rsyslog|syslog|NetworkManager|systemd|polkit|accounts-daemon|unattended|apt-|fwupd|ModemManager|bluetooth|cups|avahi)/', $base)) {
            return false;
        }

        return (bool) preg_match(
            '/^(nginx|apache2|httpd|caddy|traefik|mysql|mysqld|mariadb|mongod|mongodb|redis|redis-server|postgresql|postgres|php[\d.]*-fpm|docker|containerd|fail2ban|postfix|rabbitmq|rabbitmq-server|elasticsearch|opensearch|memcached|varnish|haproxy|supervisord|beanstalkd|sidekiq|puma|gunicorn|uwsgi|nodejs|pm2|crow|meilisearch|minio|vault|consul|nomad|clickhouse|kafka|zookeeper|prometheus|grafana|loki|vector|filebeat|metricbeat|telegraf)/',
            $base
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function statusSnapshot(Server $server, bool $canAlerts, bool $canDockerMonitoring): array
    {
        $latest = $server->latestMetric()->first();
        $hostRules = ServerAlertRule::query()
            ->where('server_id', $server->id)
            ->whereIn('metric', ['cpu', 'ram', 'disk'])
            ->where('enabled', true)
            ->count();

        $uptimeCount = UptimeCheck::query()
            ->where('server_id', $server->id)
            ->where('enabled', true)
            ->count();

        $logRules = LogAlertRule::query()
            ->where('server_id', $server->id)
            ->where('enabled', true)
            ->get(['source', 'target', 'pattern']);

        $systemdWatches = ServerSystemdWatch::query()
            ->where('server_id', $server->id)
            ->pluck('unit')
            ->map(fn ($u) => strtolower((string) $u))
            ->all();

        return [
            'has_metrics' => $latest !== null,
            'metrics_age_seconds' => $latest?->recorded_at?->diffInSeconds(now()),
            'host_critical_rules' => $hostRules,
            'uptime_checks' => $uptimeCount,
            'log_alerts' => $logRules->map(fn (LogAlertRule $r) => [
                'source' => $r->source,
                'target' => $r->target,
                'pattern' => $r->pattern,
            ])->values()->all(),
            'systemd_watches' => $systemdWatches,
            'can_alerts' => $canAlerts,
            'can_docker_monitoring' => $canDockerMonitoring,
        ];
    }

    /**
     * @param  array<string, mixed>  $status
     * @return list<array<string, mixed>>
     */
    private function hostAlertSuggestions(Server $server, array $status): array
    {
        $ready = (int) ($status['host_critical_rules'] ?? 0) >= 3;

        return [[
            'id' => 'host-critical-alerts',
            'group' => 'host',
            'title' => 'Host critical alerts (CPU / RAM / disk)',
            'description' => $ready
                ? 'Already active — email when CPU, RAM, or disk stays above 90%, or the server is unreachable.'
                : 'Email when CPU, RAM, or disk stays above 90%. Also covers unreachable servers.',
            'recommended' => true,
            'already_configured' => $ready,
            'action' => 'ensure_host_alerts',
            'payload' => [],
        ]];
    }

    /**
     * @param  array<string, mixed>  $status
     * @return list<array<string, mixed>>
     */
    private function uptimeSuggestions(Server $server, array $status): array
    {
        $suggestions = [];
        $existingUrls = UptimeCheck::query()
            ->where('server_id', $server->id)
            ->where('type', UptimeCheck::TYPE_HTTP)
            ->pluck('url')
            ->filter()
            ->map(fn ($u) => rtrim((string) $u, '/'))
            ->all();

        $statusPages = $this->statusPageOptions($server);
        $urlOptions = $this->uptimeUrlOptions($server, $existingUrls);

        $projects = $server->projects()->get(['id', 'name', 'health_check_url', 'nginx_domain']);
        foreach ($projects as $project) {
            $url = trim((string) ($project->health_check_url ?: ''));
            if ($url === '' && filled($project->nginx_domain)) {
                $url = 'https://'.ltrim((string) $project->nginx_domain, '/');
            }
            if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
                continue;
            }
            $normalized = rtrim($url, '/');
            $suggestion = [
                'id' => 'uptime-project-'.$project->id,
                'group' => 'uptime',
                'title' => 'Uptime: '.$project->name,
                'description' => 'Ping '.$url.' from outside this server.',
                'recommended' => true,
                'already_configured' => in_array($normalized, $existingUrls, true),
                'action' => 'create_uptime_http',
                'payload' => [
                    'url' => $url,
                    'name' => $project->name.' health',
                    'project_id' => $project->id,
                    'expected_status' => 200,
                ],
            ];
            if ($statusPages !== []) {
                $suggestion['status_pages'] = $statusPages;
                $suggestion['description'] .= ' Optionally add it to a public status page.';
            }
            $suggestions[] = $suggestion;
        }

        if ($suggestions === [] && (int) ($status['uptime_checks'] ?? 0) === 0) {
            $description = $urlOptions !== []
                ? 'Pick an existing check URL or status target, or enter a custom one.'
                : 'No project health URL found. Paste a public URL or /health endpoint below.';
            if ($statusPages !== []) {
                $description .= ' You can also publish it on a status page.';
            }

            $suggestions[] = [
                'id' => 'uptime-manual',
                'group' => 'uptime',
                'title' => 'Add an outside uptime check',
                'description' => $description,
                'recommended' => true,
                'already_configured' => false,
                'needs_url' => true,
                'url_options' => $urlOptions,
                'status_pages' => $statusPages,
                'action' => 'create_uptime_http',
                'payload' => [
                    'name' => $server->name.' health',
                    'expected_status' => 200,
                    'href' => route('uptime.create', ['server_id' => $server->id]),
                ],
            ];
        }

        return $suggestions;
    }

    /**
     * Existing HTTP check URLs elsewhere in the account/workspace to pick from.
     *
     * @param  list<string>  $excludeNormalized
     * @return list<array{value: string, label: string, name: string}>
     */
    private function uptimeUrlOptions(Server $server, array $excludeNormalized): array
    {
        $query = UptimeCheck::query()
            ->where('user_id', $server->user_id)
            ->where('type', UptimeCheck::TYPE_HTTP)
            ->whereNotNull('url')
            ->where('url', '!=', '')
            ->orderBy('name')
            ->limit(40);

        if ($server->team_id) {
            $query->where(function ($q) use ($server) {
                $q->whereNull('team_id')->orWhere('team_id', $server->team_id);
            });
        }

        $options = [];
        $seen = [];
        foreach ($query->get(['name', 'url', 'server_id']) as $check) {
            $url = trim((string) $check->url);
            $normalized = rtrim($url, '/');
            if ($url === '' || isset($seen[$normalized]) || in_array($normalized, $excludeNormalized, true)) {
                continue;
            }
            if (! filter_var($url, FILTER_VALIDATE_URL)) {
                continue;
            }
            $seen[$normalized] = true;
            $options[] = [
                'value' => $url,
                'name' => (string) $check->name,
                'label' => $check->name.' — '.$url,
            ];
        }

        return $options;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function statusPageOptions(Server $server): array
    {
        $query = StatusPage::query()
            ->where('user_id', $server->user_id)
            ->orderBy('name')
            ->limit(30);

        if ($server->team_id) {
            $query->where(function ($q) use ($server) {
                $q->whereNull('team_id')->orWhere('team_id', $server->team_id);
            });
        }

        return $query->get(['id', 'name'])
            ->map(fn (StatusPage $p) => [
                'id' => (int) $p->id,
                'name' => (string) $p->name,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array{installed: bool, items: list<array{name: string, state: ?string, status: ?string}>}  $docker
     * @param  array<string, mixed>  $status
     * @return list<array<string, mixed>>
     */
    private function dockerSuggestions(Server $server, array $docker, array $status): array
    {
        if (! ($docker['installed'] ?? false)) {
            return [];
        }

        $suggestions = [];
        $existing = collect($status['log_alerts'] ?? [])
            ->filter(fn ($r) => ($r['source'] ?? '') === 'docker')
            ->map(fn ($r) => strtolower(($r['target'] ?? '').'|'.($r['pattern'] ?? '')))
            ->all();

        $ignore = $server->infraIgnoreDockerNames();
        $pattern = 'error|panic|OOM';

        foreach (array_slice($docker['items'] ?? [], 0, 12) as $item) {
            $name = (string) ($item['name'] ?? '');
            if ($name === '' || in_array($name, $ignore, true)) {
                continue;
            }
            // Skip obvious infra sidecars for default suggestions
            if (preg_match('/(exporter|cadvisor|node-exporter|watchtower)/i', $name)) {
                continue;
            }
            $key = strtolower($name.'|'.$pattern);
            $suggestions[] = [
                'id' => 'log-docker-'.$name,
                'group' => 'docker',
                'title' => 'Docker logs: '.$name,
                'description' => 'Alert on error / panic / OOM in container logs. Unhealthy containers already notify automatically.',
                'recommended' => in_array(strtolower((string) ($item['state'] ?? '')), ['running', ''], true),
                'already_configured' => in_array($key, $existing, true),
                'action' => 'create_log_alert',
                'payload' => [
                    'source' => 'docker',
                    'target' => $name,
                    'pattern' => $pattern,
                ],
            ];
        }

        return $suggestions;
    }

    /**
     * @param  array{installed: bool, items: list<array{name: string, status: ?string, restarts: mixed}>}  $pm2
     * @param  array<string, mixed>  $status
     * @return list<array<string, mixed>>
     */
    private function pm2Suggestions(Server $server, array $pm2, array $status): array
    {
        if (! ($pm2['installed'] ?? false)) {
            return [];
        }

        $suggestions = [];
        $existing = collect($status['log_alerts'] ?? [])
            ->filter(fn ($r) => ($r['source'] ?? '') === 'pm2')
            ->map(fn ($r) => strtolower(($r['target'] ?? '').'|'.($r['pattern'] ?? '')))
            ->all();

        $pattern = 'error|uncaught|ECONNREFUSED|OOM';

        foreach (array_slice($pm2['items'] ?? [], 0, 12) as $item) {
            $name = (string) ($item['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $key = strtolower($name.'|'.$pattern);
            $suggestions[] = [
                'id' => 'log-pm2-'.$name,
                'group' => 'pm2',
                'title' => 'PM2 logs: '.$name,
                'description' => 'Alert on errors in PM2 logs. Processes that leave “online” also notify automatically.',
                'recommended' => true,
                'already_configured' => in_array($key, $existing, true),
                'action' => 'create_log_alert',
                'payload' => [
                    'source' => 'pm2',
                    'target' => $name,
                    'pattern' => $pattern,
                ],
            ];
        }

        return $suggestions;
    }

    /**
     * @param  array{installed: bool, items: list<array{unit: string, active: ?string, sub: ?string, desc: ?string}>}  $systemd
     * @param  array<string, mixed>  $status
     * @return list<array<string, mixed>>
     */
    private function systemdWatchSuggestions(Server $server, array $systemd, array $status): array
    {
        if (! ($systemd['installed'] ?? false)) {
            return [];
        }

        $existing = collect($status['systemd_watches'] ?? [])
            ->map(fn ($u) => strtolower((string) $u))
            ->all();
        $ignore = array_map('strtolower', $server->infraIgnoreSystemdUnits());

        $suggestions = [];
        foreach (array_slice($systemd['items'] ?? [], 0, 16) as $item) {
            $unit = ServerSystemdWatch::normalizeUnit((string) ($item['unit'] ?? ''));
            if ($unit === '' || in_array(strtolower($unit), $ignore, true)) {
                continue;
            }
            $active = strtolower((string) ($item['active'] ?? ''));
            $desc = trim((string) ($item['desc'] ?? ''));
            $stateLabel = $active !== '' ? $active : 'unknown';
            $suggestions[] = [
                'id' => 'systemd-watch-'.$unit,
                'group' => 'systemd',
                'title' => 'Watch: '.$unit,
                'description' => $desc !== ''
                    ? "Critical alert if not active (now {$stateLabel}). {$desc}"
                    : "Critical alert when this service is not active (now {$stateLabel}).",
                'recommended' => in_array($active, ['active', ''], true)
                    || preg_match('/^(nginx|mysql|mariadb|mongod|postgresql|redis|php)/', preg_replace('/\.service$/', '', $unit) ?? $unit) === 1,
                'already_configured' => in_array(strtolower($unit), $existing, true),
                'action' => 'create_systemd_watch',
                'payload' => [
                    'unit' => $unit,
                ],
            ];
        }

        return $suggestions;
    }
}
