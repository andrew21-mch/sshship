<?php

namespace App\Services;

use App\Models\LogAlertRule;
use App\Models\Project;
use App\Models\Server;
use App\Models\ServerAlertRule;
use App\Models\ServerMetric;
use App\Models\UptimeCheck;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Account-wide monitoring overview + bulk apply helpers.
 * Per-server Docker/PM2 discovery stays on each server page.
 */
class AccountMonitoringService
{
    public function __construct(
        private readonly DefaultServerCriticalAlerts $criticalAlerts,
    ) {}

    /**
     * @param  Collection<int, Server>  $servers
     * @return list<array<string, mixed>>
     */
    public function serverRows(Collection $servers): array
    {
        if ($servers->isEmpty()) {
            return [];
        }

        $serverIds = $servers->pluck('id')->all();

        $hostRuleCounts = ServerAlertRule::query()
            ->whereIn('server_id', $serverIds)
            ->whereIn('metric', ['cpu', 'ram', 'disk'])
            ->where('enabled', true)
            ->selectRaw('server_id, count(*) as c')
            ->groupBy('server_id')
            ->pluck('c', 'server_id');

        $uptimeCounts = UptimeCheck::query()
            ->whereIn('server_id', $serverIds)
            ->where('enabled', true)
            ->selectRaw('server_id, count(*) as c')
            ->groupBy('server_id')
            ->pluck('c', 'server_id');

        $logAlertCounts = LogAlertRule::query()
            ->whereIn('server_id', $serverIds)
            ->where('enabled', true)
            ->selectRaw('server_id, count(*) as c')
            ->groupBy('server_id')
            ->pluck('c', 'server_id');

        $projectsMissingUptime = $this->projectsMissingUptimeByServer($servers);
        $sparkByServer = $this->sparklineSeriesByServer($serverIds);

        $rows = [];
        foreach ($servers as $server) {
            $hostRules = (int) ($hostRuleCounts[$server->id] ?? 0);
            $latest = $server->latestMetric;
            $missingUptime = $projectsMissingUptime[$server->id] ?? [];
            $spark = $sparkByServer[$server->id] ?? [];

            $rows[] = [
                'server' => $server,
                'host_alerts_ready' => $hostRules >= 3,
                'host_alert_rules' => $hostRules,
                'uptime_checks' => (int) ($uptimeCounts[$server->id] ?? 0),
                'log_alerts' => (int) ($logAlertCounts[$server->id] ?? 0),
                'projects_missing_uptime' => count($missingUptime),
                'has_metrics' => $latest !== null,
                'metrics_age_seconds' => $latest?->recorded_at?->diffInSeconds(now()),
                'cpu' => $latest !== null ? round((float) ($latest->cpu_percent ?? 0), 1) : null,
                'ram' => $latest !== null ? $latest->ramPercent() : null,
                'disk' => $latest !== null ? $latest->diskPercent() : null,
                'sparkline' => $spark !== [] ? $spark : ($latest !== null ? [[
                    'cpu' => round((float) ($latest->cpu_percent ?? 0), 1),
                    'ram' => $latest->ramPercent(),
                    'disk' => $latest->diskPercent(),
                    'ts' => $latest->recorded_at?->format('H:i') ?? '',
                ]] : []),
                'suggestions_url' => route('servers.monitoring.suggestions', $server),
                'apply_url' => route('servers.monitoring.apply', $server),
                'server_href' => route('servers.show', $server),
            ];
        }

        return $rows;
    }

    /**
     * Last-hour CPU/RAM/disk points per server for table sparklines.
     *
     * @param  list<int>  $serverIds
     * @return array<int, list<array{cpu: float, ram: float, disk: float, ts: string}>>
     */
    private function sparklineSeriesByServer(array $serverIds): array
    {
        if ($serverIds === []) {
            return [];
        }

        $metrics = ServerMetric::query()
            ->whereIn('server_id', $serverIds)
            ->where('recorded_at', '>=', now()->subHour())
            ->orderBy('recorded_at')
            ->get([
                'server_id',
                'cpu_percent',
                'ram_used_mb',
                'ram_total_mb',
                'disk_used_gb',
                'disk_total_gb',
                'recorded_at',
            ]);

        $grouped = [];
        foreach ($metrics as $m) {
            $grouped[$m->server_id][] = [
                'cpu' => round((float) ($m->cpu_percent ?? 0), 1),
                'ram' => $m->ramPercent(),
                'disk' => $m->diskPercent(),
                'ts' => $m->recorded_at?->format('H:i') ?? '',
            ];
        }

        // Cap points so many servers stay light in the DOM/JS payload.
        foreach ($grouped as $serverId => $points) {
            $n = count($points);
            if ($n <= 48) {
                continue;
            }
            $step = (int) ceil($n / 48);
            $down = [];
            for ($i = 0; $i < $n; $i += $step) {
                $down[] = $points[$i];
            }
            if (($n - 1) % $step !== 0) {
                $down[] = $points[$n - 1];
            }
            $grouped[$serverId] = $down;
        }

        return $grouped;
    }

    /**
     * @param  Collection<int, Server>  $servers
     * @param  list<int>  $serverIds  empty = all given servers
     * @return array{ok: bool, applied: list<array{server_id:int, name:string, message:string}>, skipped: list<array{server_id:int, name:string, message:string}>}
     */
    public function applyHostAlerts(Collection $servers, array $serverIds, User $actor): array
    {
        $targets = $this->filterServers($servers, $serverIds);
        $applied = [];
        $skipped = [];

        foreach ($targets as $server) {
            try {
                $this->criticalAlerts->ensureFor($server);
                $applied[] = [
                    'server_id' => $server->id,
                    'name' => $server->name,
                    'message' => 'Host critical alerts on',
                ];
            } catch (\Throwable $e) {
                $skipped[] = [
                    'server_id' => $server->id,
                    'name' => $server->name,
                    'message' => $e->getMessage(),
                ];
            }
        }

        return ['ok' => true, 'applied' => $applied, 'skipped' => $skipped];
    }

    /**
     * Create HTTP uptime checks for projects that have a health URL / domain
     * but no matching uptime check yet.
     *
     * @param  Collection<int, Server>  $servers
     * @param  list<int>  $serverIds
     * @return array{ok: bool, applied: list<array{server_id:int, name:string, message:string}>, skipped: list<array{server_id:int, name:string, message:string}>}
     */
    public function applyProjectUptime(Collection $servers, array $serverIds, User $actor): array
    {
        $targets = $this->filterServers($servers, $serverIds);
        $missing = $this->projectsMissingUptimeByServer($targets);
        $applied = [];
        $skipped = [];

        foreach ($targets as $server) {
            $projects = $missing[$server->id] ?? [];
            if ($projects === []) {
                $skipped[] = [
                    'server_id' => $server->id,
                    'name' => $server->name,
                    'message' => 'No missing project uptime checks',
                ];
                continue;
            }

            $created = 0;
            foreach ($projects as $project) {
                $url = $this->projectHealthUrl($project);
                if ($url === null) {
                    continue;
                }
                UptimeCheck::query()->create([
                    'user_id' => $actor->id,
                    'team_id' => $server->team_id,
                    'server_id' => $server->id,
                    'project_id' => $project->id,
                    'name' => $project->name.' health',
                    'enabled' => true,
                    'type' => UptimeCheck::TYPE_HTTP,
                    'url' => $url,
                    'expected_status' => 200,
                    'interval_seconds' => 60,
                    'timeout_seconds' => 10,
                    'failure_threshold' => 2,
                    'recovery_threshold' => 2,
                ]);
                $created++;
            }

            if ($created > 0) {
                $applied[] = [
                    'server_id' => $server->id,
                    'name' => $server->name,
                    'message' => "Created {$created} uptime check(s)",
                ];
            } else {
                $skipped[] = [
                    'server_id' => $server->id,
                    'name' => $server->name,
                    'message' => 'Nothing to create',
                ];
            }
        }

        return ['ok' => true, 'applied' => $applied, 'skipped' => $skipped];
    }

    /**
     * @param  Collection<int, Server>  $servers
     * @return array<int, list<Project>>
     */
    private function projectsMissingUptimeByServer(Collection $servers): array
    {
        if ($servers->isEmpty()) {
            return [];
        }

        $serverIds = $servers->pluck('id')->all();
        $projects = Project::query()
            ->whereIn('server_id', $serverIds)
            ->get(['id', 'server_id', 'name', 'health_check_url', 'nginx_domain']);

        $existing = UptimeCheck::query()
            ->whereIn('server_id', $serverIds)
            ->where('type', UptimeCheck::TYPE_HTTP)
            ->whereNotNull('url')
            ->get(['server_id', 'url', 'project_id']);

        $urlsByServer = [];
        $projectIdsWithCheck = [];
        foreach ($existing as $check) {
            $normalized = rtrim((string) $check->url, '/');
            $urlsByServer[$check->server_id][$normalized] = true;
            if ($check->project_id) {
                $projectIdsWithCheck[(int) $check->project_id] = true;
            }
        }

        $out = [];
        foreach ($projects as $project) {
            if (isset($projectIdsWithCheck[$project->id])) {
                continue;
            }
            $url = $this->projectHealthUrl($project);
            if ($url === null) {
                continue;
            }
            $normalized = rtrim($url, '/');
            if (isset($urlsByServer[$project->server_id][$normalized])) {
                continue;
            }
            $out[$project->server_id][] = $project;
        }

        return $out;
    }

    private function projectHealthUrl(Project $project): ?string
    {
        $url = trim((string) ($project->health_check_url ?: ''));
        if ($url === '' && filled($project->nginx_domain)) {
            $url = 'https://'.ltrim((string) $project->nginx_domain, '/');
        }
        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        return $url;
    }

    /**
     * @param  Collection<int, Server>  $servers
     * @param  list<int>  $serverIds
     * @return Collection<int, Server>
     */
    private function filterServers(Collection $servers, array $serverIds): Collection
    {
        $serverIds = array_values(array_filter(array_map('intval', $serverIds)));
        if ($serverIds === []) {
            return $servers->values();
        }

        $allowed = array_flip($serverIds);

        return $servers->filter(fn (Server $s) => isset($allowed[$s->id]))->values();
    }
}
