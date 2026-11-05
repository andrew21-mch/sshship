<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\InAppNotification;
use App\Models\AuditLog;
use App\Models\Server;
use App\Models\ServerMetric;
use App\Services\PlanLimits;
use App\Services\DiskGrowthService;
use App\Services\DockerContainerActionService;
use App\Services\Executor\ExecutorClient;
use App\Services\ServerMetricsTimeseries;
use App\Services\ServerRuntimeInspect;
use App\Support\LatestServerMetricQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonitoringController extends Controller
{
    public function __construct(
        private readonly ServerMetricsTimeseries $timeseries,
        private readonly ServerRuntimeInspect $runtime,
        private readonly DockerContainerActionService $dockerActions,
        private readonly ExecutorClient $executor,
        private readonly \App\Services\ServerService $serverService,
        private readonly \App\Services\ServerProviderDetector $providers,
    ) {}

    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();
        $limits = PlanLimits::for($user);
        $metricsEnabled = $limits->can('metrics');

        $servers = $this->teamAccess($request)
            ->serversQuery()
            ->with('group:id,name')
            ->orderBy('name')
            ->get(['id', 'public_id', 'name', 'host', 'port', 'server_group_id', 'provider', 'provider_source']);

        foreach ($servers as $server) {
            if (! $server->provider && $server->provider_source !== 'manual' && $server->provider_source !== 'detected') {
                $this->serverService->detectProviderIfMissing($server);
            }
        }

        $groups = app(\App\Services\ServerGroupService::class)
            ->queryForUser($user)
            ->get(['id', 'name'])
            ->map(fn ($g) => ['id' => $g->id, 'name' => $g->name])
            ->values()
            ->all();

        $latestByServer = collect();
        if ($metricsEnabled && $servers->isNotEmpty()) {
            $latestByServer = LatestServerMetricQuery::collectionForServerIds(
                $servers->pluck('id')->all()
            )->keyBy('server_id');
        }

        $items = $servers->map(function (Server $server) use ($metricsEnabled, $latestByServer) {
            /** @var ServerMetric|null $latest */
            $latest = $latestByServer->get($server->id);

            $payload = [
                'id' => $server->id,
                'public_id' => $server->public_id,
                'name' => $server->name,
                'host' => $server->host,
                'port' => $server->port,
                'provider' => $server->provider,
                'provider_label' => $this->providers->label($server->provider),
                'provider_source' => $server->provider_source,
                'group' => $server->group ? [
                    'id' => $server->group->id,
                    'name' => $server->group->name,
                ] : null,
                'latest' => null,
                'sparkline' => [],
            ];

            if (! $metricsEnabled || $latest === null) {
                return $payload;
            }

            $payload['latest'] = [
                'recorded_at' => $latest->recorded_at?->toIso8601String(),
                'cpu' => round($latest->cpu_percent ?? 0, 1),
                'ram_pct' => $latest->ramPercent(),
                'disk_pct' => $latest->diskPercent(),
                'load' => $latest->load_avg,
            ];
            $payload['sparkline'] = $this->timeseries->sparklineForServer($server->id, 60);

            return $payload;
        });

        return response()->json([
            'metrics_enabled' => $metricsEnabled,
            'plan' => $limits->planLabel(),
            'groups' => $groups,
            'servers' => $items,
        ]);
    }

    /**
     * Fleet disk growth forecasts from daily mount history.
     */
    public function diskGrowth(Request $request): JsonResponse
    {
        $limits = PlanLimits::for($request->user());
        if ($limits->cannot('metrics')) {
            return response()->json([
                'error' => $limits->upgradeMessage('metrics'),
                'upgrade_required' => true,
            ], 403);
        }

        $servers = $this->teamAccess($request)
            ->serversQuery()
            ->orderBy('name')
            ->get(['id', 'public_id', 'name']);

        $service = app(DiskGrowthService::class);
        $items = [];

        foreach ($servers as $server) {
            foreach ($service->analyze($server) as $row) {
                $items[] = [
                    'server_id' => $server->id,
                    'server_public_id' => $server->public_id,
                    'server_name' => $server->name,
                    'mount' => $row['mount'] ?? null,
                    'fs' => $row['fs'] ?? null,
                    'used_gb' => $row['used_gb'] ?? null,
                    'size_gb' => $row['size_gb'] ?? null,
                    'avail_gb' => $row['avail_gb'] ?? null,
                    'use_percent' => $row['use_percent'] ?? null,
                    'samples' => $row['samples'] ?? null,
                    'span_days' => $row['span_days'] ?? null,
                    'growth_gb_per_day' => $row['growth_gb_per_day'] ?? null,
                    'days_until_full' => $row['days_until_full'] ?? null,
                    'full_at' => $row['full_at'] ?? null,
                    'trend' => $row['trend'] ?? null,
                    'confidence' => $row['confidence'] ?? null,
                    'message' => $row['message'] ?? null,
                ];
            }
        }

        usort($items, static function (array $a, array $b): int {
            $aEta = $a['days_until_full'];
            $bEta = $b['days_until_full'];
            $aGrowing = ($a['trend'] ?? '') === 'growing';
            $bGrowing = ($b['trend'] ?? '') === 'growing';
            if ($aGrowing !== $bGrowing) {
                return $aGrowing ? -1 : 1;
            }
            if ($aEta !== null || $bEta !== null) {
                if ($aEta === null) {
                    return 1;
                }
                if ($bEta === null) {
                    return -1;
                }
                if ($aEta !== $bEta) {
                    return $aEta <=> $bEta;
                }
            }

            $byServer = strcmp((string) $a['server_name'], (string) $b['server_name']);
            if ($byServer !== 0) {
                return $byServer;
            }

            return strcmp((string) ($a['mount'] ?? ''), (string) ($b['mount'] ?? ''));
        });

        $atRisk = collect($items)
            ->filter(fn ($r) => ($r['trend'] ?? '') === 'growing'
                && $r['days_until_full'] !== null
                && $r['days_until_full'] <= (int) config('stackpilot.metrics.disk_growth.alert_eta_days', 14))
            ->count();

        return response()->json([
            'lookback_days' => (int) config('stackpilot.metrics.disk_growth.lookback_days', 14),
            'alert_eta_days' => (int) config('stackpilot.metrics.disk_growth.alert_eta_days', 14),
            'servers_scanned' => $servers->count(),
            'at_risk' => $atRisk,
            'items' => array_values($items),
        ]);
    }

    public function serverMetrics(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);

        $limits = PlanLimits::for($request->user());
        if ($limits->cannot('metrics')) {
            return response()->json([
                'error' => $limits->upgradeMessage('metrics'),
                'upgrade_required' => true,
            ], 403);
        }

        $data = $request->validate([
            'range' => ['nullable', 'string', 'in:'.implode(',', ServerMetricsTimeseries::RANGES)],
        ]);

        $range = $data['range'] ?? '1h';

        return response()->json($this->timeseries->forServer($server, $range));
    }

    public function serverFilesystems(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);

        $limits = PlanLimits::for($request->user());
        if ($limits->cannot('metrics')) {
            return response()->json([
                'error' => $limits->upgradeMessage('metrics'),
                'upgrade_required' => true,
            ], 403);
        }

        $latest = LatestServerMetricQuery::firstForServer($server->id);
        $rows = is_array($latest?->filesystems) ? $latest->filesystems : [];
        $growth = app(DiskGrowthService::class);
        $growthByMount = collect($growth->analyze($server))->keyBy('mount');

        $filesystems = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! $growth->isTrackableMount($row)) {
                continue;
            }
            $mount = (string) ($row['mount'] ?? '');
            $growthRow = $growthByMount->get($mount) ?? $growthByMount->get(rtrim($mount, '/') ?: '/');
            $filesystems[] = [
                'fs' => $row['fs'] ?? null,
                'mount' => $row['mount'] ?? null,
                'size_gb' => isset($row['size_gb']) ? round((float) $row['size_gb'], 2) : null,
                'used_gb' => isset($row['used_gb']) ? round((float) $row['used_gb'], 2) : null,
                'avail_gb' => isset($row['avail_gb']) ? round((float) $row['avail_gb'], 2) : null,
                'use_percent' => isset($row['use_percent']) ? round((float) $row['use_percent'], 1) : null,
                'growth_gb_per_day' => is_array($growthRow) ? ($growthRow['growth_gb_per_day'] ?? null) : null,
                'days_until_full' => is_array($growthRow) ? ($growthRow['days_until_full'] ?? null) : null,
                'full_at' => is_array($growthRow) ? ($growthRow['full_at'] ?? null) : null,
                'trend' => is_array($growthRow) ? ($growthRow['trend'] ?? null) : null,
                'confidence' => is_array($growthRow) ? ($growthRow['confidence'] ?? null) : null,
                'message' => is_array($growthRow) ? ($growthRow['message'] ?? null) : null,
            ];
        }

        // Include mounts that have history but aren't in the latest raw sample
        foreach ($growthByMount as $mount => $growthRow) {
            $exists = collect($filesystems)->contains(fn ($f) => ($f['mount'] ?? null) === $mount);
            if ($exists || ! is_array($growthRow)) {
                continue;
            }
            $filesystems[] = [
                'fs' => $growthRow['fs'] ?? null,
                'mount' => $mount,
                'size_gb' => $growthRow['size_gb'] ?? null,
                'used_gb' => $growthRow['used_gb'] ?? null,
                'avail_gb' => $growthRow['avail_gb'] ?? null,
                'use_percent' => $growthRow['use_percent'] ?? null,
                'growth_gb_per_day' => $growthRow['growth_gb_per_day'] ?? null,
                'days_until_full' => $growthRow['days_until_full'] ?? null,
                'full_at' => $growthRow['full_at'] ?? null,
                'trend' => $growthRow['trend'] ?? null,
                'confidence' => $growthRow['confidence'] ?? null,
                'message' => $growthRow['message'] ?? null,
            ];
        }

        usort($filesystems, static function (array $a, array $b): int {
            $aEta = $a['days_until_full'];
            $bEta = $b['days_until_full'];
            if ($aEta !== null || $bEta !== null) {
                if ($aEta === null) {
                    return 1;
                }
                if ($bEta === null) {
                    return -1;
                }
                if ($aEta !== $bEta) {
                    return $aEta <=> $bEta;
                }
            }

            return strcmp((string) ($a['mount'] ?? ''), (string) ($b['mount'] ?? ''));
        });

        return response()->json([
            'server_id' => $server->id,
            'recorded_at' => $latest?->recorded_at?->toIso8601String(),
            'filesystems' => array_values($filesystems),
            'disk_growth' => array_values($growthByMount->all()),
        ]);
    }

    public function serverRuntime(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);

        $limits = PlanLimits::for($request->user());
        if ($limits->cannot('metrics') && $limits->cannot('docker_monitoring')) {
            return response()->json([
                'error' => $limits->upgradeMessage('metrics'),
                'upgrade_required' => true,
            ], 403);
        }

        $live = $limits->can('docker_monitoring');

        return response()->json([
            'docker_monitoring' => $live,
            ...$this->runtime->snapshot($server, $live),
        ]);
    }

    public function serverAnnotations(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);

        $limits = PlanLimits::for($request->user());
        if ($limits->cannot('metrics')) {
            return response()->json([
                'error' => $limits->upgradeMessage('metrics'),
                'upgrade_required' => true,
            ], 403);
        }

        $data = $request->validate([
            'range' => ['nullable', 'string', 'in:'.implode(',', ServerMetricsTimeseries::RANGES)],
        ]);

        $range = $this->timeseries->normalizeRange($data['range'] ?? '1h');
        [$from, $to] = $this->timeseries->windowForRange($range);

        $annotations = [];

        $deployments = Deployment::query()
            ->where('server_id', $server->id)
            ->whereIn('status', [Deployment::STATUS_SUCCESS, Deployment::STATUS_FAILED])
            ->where(function ($q) use ($from, $to): void {
                $q->whereBetween('completed_at', [$from, $to])
                    ->orWhere(function ($q2) use ($from, $to): void {
                        $q2->whereNull('completed_at')->whereBetween('started_at', [$from, $to]);
                    });
            })
            ->with('project:id,name')
            ->orderByRaw('COALESCE(completed_at, started_at) asc')
            ->limit(40)
            ->get();

        foreach ($deployments as $deployment) {
            $ts = $deployment->completed_at ?? $deployment->started_at;
            if ($ts === null) {
                continue;
            }
            $sha = $deployment->deployed_sha
                ? substr((string) $deployment->deployed_sha, 0, 7)
                : null;
            $projectName = $deployment->project?->name ?? 'Deploy';
            $ok = $deployment->status === Deployment::STATUS_SUCCESS;

            $annotations[] = [
                'id' => 'deploy-'.$deployment->id,
                'kind' => 'deploy',
                'ts' => $ts->toIso8601String(),
                'label' => $ok ? 'Deploy' : 'Deploy failed',
                'status' => $deployment->status,
                'detail' => trim($projectName.($sha ? ' · '.$sha : '').($deployment->is_rollback ? ' · rollback' : '')),
            ];
        }

        $linkNeedleId = '/servers/'.$server->id;
        $linkNeedlePublic = $server->public_id ? '/servers/'.$server->public_id : null;
        $serverName = trim((string) $server->name);

        $alerts = InAppNotification::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('type', ['alert', 'critical'])
            ->whereBetween('created_at', [$from, $to])
            ->where(function ($q) use ($linkNeedleId, $linkNeedlePublic, $serverName): void {
                $q->where(function ($linkQ) use ($linkNeedleId, $linkNeedlePublic): void {
                    // Match /servers/{id} without also matching /servers/{id}{extraDigit}
                    foreach (array_filter([$linkNeedleId, $linkNeedlePublic]) as $needle) {
                        $linkQ->orWhere('link', 'like', '%'.$needle)
                            ->orWhere('link', 'like', '%'.$needle.'/%')
                            ->orWhere('link', 'like', '%'.$needle.'?%')
                            ->orWhere('link', 'like', '%'.$needle.'#%');
                    }
                });
                if ($serverName !== '') {
                    $q->orWhere('title', 'like', '%'.$serverName.'%')
                        ->orWhere('body', 'like', '%'.$serverName.'%');
                }
            })
            ->latest()
            ->limit(40)
            ->get();

        foreach ($alerts as $alert) {
            $annotations[] = [
                'id' => 'alert-'.$alert->id,
                'kind' => 'alert',
                'ts' => $alert->created_at?->toIso8601String(),
                'label' => $alert->type === 'critical' ? 'Critical' : 'Alert',
                'status' => $alert->type,
                'detail' => $alert->title,
            ];
        }

        usort($annotations, static function (array $a, array $b): int {
            return strcmp((string) ($a['ts'] ?? ''), (string) ($b['ts'] ?? ''));
        });

        return response()->json([
            'server_id' => $server->id,
            'range' => $range,
            'from' => $from->toIso8601String(),
            'to' => $to->toIso8601String(),
            'annotations' => array_values($annotations),
        ]);
    }

    public function dockerLogs(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);

        $limits = PlanLimits::for($request->user());
        if ($limits->cannot('docker_monitoring')) {
            return response()->json([
                'error' => $limits->upgradeMessage('docker_monitoring'),
                'upgrade_required' => true,
            ], 403);
        }

        if ($server->isLikelyUnreachable()) {
            return response()->json([
                'ok' => false,
                'message' => 'Server looks unreachable; log peek skipped.',
            ], 422);
        }

        $data = $request->validate([
            'container' => ['required', 'string', 'max:200'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:2000'],
            'since_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'filter' => ['nullable', 'string', 'max:200'],
        ]);

        $result = $this->runtime->dockerLogs(
            $server,
            $data['container'],
            (int) ($data['lines'] ?? 150),
            (int) ($data['since_minutes'] ?? 0),
            (string) ($data['filter'] ?? ''),
        );

        if (! ($result['ok'] ?? false)) {
            return response()->json([
                'ok' => false,
                'message' => $result['message'] ?? 'Executor error',
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'docker' => $result['installed'],
            'logs' => $result['logs'],
            'container' => $data['container'],
        ]);
    }

    public function dockerAction(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerOperate($request, $server);

        $limits = PlanLimits::for($request->user());
        if ($limits->cannot('docker_monitoring')) {
            return response()->json([
                'error' => $limits->upgradeMessage('docker_monitoring'),
                'upgrade_required' => true,
            ], 403);
        }

        $data = $request->validate([
            'action' => ['required', 'string', Rule::in(DockerContainerActionService::ACTIONS)],
            'container' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9][A-Za-z0-9_.-]{0,199}$/'],
            'confirmation' => ['required', 'string', 'max:200'],
        ]);

        $confirm = (string) $data['confirmation'];
        $expected = (string) $data['container'];
        if ($confirm === '' || strlen($confirm) !== strlen($expected) || ! hash_equals($expected, $confirm)) {
            return response()->json([
                'ok' => false,
                'message' => 'Type the container name exactly to confirm this action.',
                'errors' => ['confirmation' => ['Type the container name exactly to confirm this action.']],
            ], 422);
        }

        $result = $this->dockerActions->run($server, $data['action'], $data['container']);

        AuditLog::record('server.docker_action', $server, [
            'action' => $data['action'],
            'container' => $data['container'],
            'ok' => (bool) ($result['ok'] ?? false),
        ], $request->user());

        return response()->json([
            'ok' => (bool) ($result['ok'] ?? false),
            'action' => $data['action'],
            'container' => $data['container'],
            'output' => $result['output'] ?? '',
            'message' => $result['message'] ?? null,
        ], ($result['ok'] ?? false) ? 200 : 422);
    }

    public function pm2Logs(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);

        $limits = PlanLimits::for($request->user());
        if ($limits->cannot('docker_monitoring')) {
            return response()->json([
                'error' => $limits->upgradeMessage('docker_monitoring'),
                'upgrade_required' => true,
            ], 403);
        }

        if ($server->isLikelyUnreachable()) {
            return response()->json([
                'ok' => false,
                'message' => 'Server looks unreachable; log peek skipped.',
            ], 422);
        }

        $data = $request->validate([
            'process' => ['required', 'string', 'max:200', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:2000'],
            'filter' => ['nullable', 'string', 'max:200'],
        ]);

        $result = $this->runtime->pm2Logs(
            $server,
            $data['process'],
            (int) ($data['lines'] ?? 150),
            (string) ($data['filter'] ?? ''),
        );

        if (! ($result['ok'] ?? false)) {
            return response()->json([
                'ok' => false,
                'message' => $result['message'] ?? 'Executor error',
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'pm2' => $result['installed'],
            'logs' => $result['logs'],
            'process' => $data['process'],
        ]);
    }

    public function journalLogs(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);

        $limits = PlanLimits::for($request->user());
        if ($limits->cannot('docker_monitoring')) {
            return response()->json([
                'error' => $limits->upgradeMessage('docker_monitoring'),
                'upgrade_required' => true,
            ], 403);
        }

        if ($server->isLikelyUnreachable()) {
            return response()->json([
                'ok' => false,
                'message' => 'Server looks unreachable; log peek skipped.',
            ], 422);
        }

        $data = $request->validate([
            'unit' => ['required', 'string', 'max:200'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:2000'],
            'since_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'filter' => ['nullable', 'string', 'max:200'],
        ]);

        $result = $this->runtime->journalLogs(
            $server,
            $data['unit'],
            (int) ($data['lines'] ?? 150),
            (int) ($data['since_minutes'] ?? 0),
            (string) ($data['filter'] ?? ''),
        );

        if (! ($result['ok'] ?? false)) {
            return response()->json([
                'ok' => false,
                'message' => $result['message'] ?? 'Executor error',
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'journal' => $result['installed'],
            'logs' => $result['logs'],
            'unit' => $data['unit'],
        ]);
    }

    public function dockerLogsDownload(Request $request, Server $server): StreamedResponse|JsonResponse
    {
        $this->authorizeServerView($request, $server);
        if ($denied = $this->denyUnlessDockerMonitoring($request)) {
            return $denied;
        }

        $data = $request->validate([
            'container' => ['required', 'string', 'max:200'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:5000'],
            'since_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'filter' => ['nullable', 'string', 'max:200'],
        ]);

        $result = $this->runtime->dockerLogs(
            $server,
            $data['container'],
            (int) ($data['lines'] ?? 500),
            (int) ($data['since_minutes'] ?? 0),
            (string) ($data['filter'] ?? ''),
        );

        if (! ($result['ok'] ?? false)) {
            return response()->json(['ok' => false, 'message' => $result['message'] ?? 'Executor error'], 422);
        }

        $filename = $this->safeLogFilename('docker-'.$data['container'].'-logs.txt');

        return response()->streamDownload(function () use ($result) {
            echo (string) ($result['logs'] ?? '');
        }, $filename, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function pm2LogsDownload(Request $request, Server $server): StreamedResponse|JsonResponse
    {
        $this->authorizeServerView($request, $server);
        if ($denied = $this->denyUnlessDockerMonitoring($request)) {
            return $denied;
        }

        $data = $request->validate([
            'process' => ['required', 'string', 'max:200', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:5000'],
            'filter' => ['nullable', 'string', 'max:200'],
        ]);

        $result = $this->runtime->pm2Logs(
            $server,
            $data['process'],
            (int) ($data['lines'] ?? 500),
            (string) ($data['filter'] ?? ''),
        );

        if (! ($result['ok'] ?? false)) {
            return response()->json(['ok' => false, 'message' => $result['message'] ?? 'Executor error'], 422);
        }

        $filename = $this->safeLogFilename('pm2-'.$data['process'].'-logs.txt');

        return response()->streamDownload(function () use ($result) {
            echo (string) ($result['logs'] ?? '');
        }, $filename, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function journalLogsDownload(Request $request, Server $server): StreamedResponse|JsonResponse
    {
        $this->authorizeServerView($request, $server);
        if ($denied = $this->denyUnlessDockerMonitoring($request)) {
            return $denied;
        }

        $data = $request->validate([
            'unit' => ['required', 'string', 'max:200'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:5000'],
            'since_minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
            'filter' => ['nullable', 'string', 'max:200'],
        ]);

        $result = $this->runtime->journalLogs(
            $server,
            $data['unit'],
            (int) ($data['lines'] ?? 500),
            (int) ($data['since_minutes'] ?? 0),
            (string) ($data['filter'] ?? ''),
        );

        if (! ($result['ok'] ?? false)) {
            return response()->json(['ok' => false, 'message' => $result['message'] ?? 'Executor error'], 422);
        }

        $filename = $this->safeLogFilename('journal-'.$data['unit'].'.txt');

        return response()->streamDownload(function () use ($result) {
            echo (string) ($result['logs'] ?? '');
        }, $filename, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function dockerLogsStream(Request $request, Server $server): StreamedResponse|JsonResponse
    {
        $this->authorizeServerOperate($request, $server);
        if ($denied = $this->denyUnlessDockerMonitoring($request)) {
            return $denied;
        }

        $data = $request->validate([
            'container' => ['required', 'string', 'max:200'],
            'tail' => ['nullable', 'integer', 'min:10', 'max:5000'],
        ]);

        $url = rtrim($this->executor->baseUrl(), '/').'/stream/docker?container='
            .urlencode($data['container']).'&tail='.((int) ($data['tail'] ?? 200));

        return $this->proxyExecutorSse($url, $server->executorSshPayload());
    }

    public function pm2LogsStream(Request $request, Server $server): StreamedResponse|JsonResponse
    {
        $this->authorizeServerOperate($request, $server);
        if ($denied = $this->denyUnlessDockerMonitoring($request)) {
            return $denied;
        }

        $data = $request->validate([
            'process' => ['required', 'string', 'max:200', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:5000'],
        ]);

        $url = rtrim($this->executor->baseUrl(), '/').'/stream/pm2?process='
            .urlencode($data['process']).'&lines='.((int) ($data['lines'] ?? 200));

        return $this->proxyExecutorSse($url, $server->executorSshPayload());
    }

    public function journalLogsStream(Request $request, Server $server): StreamedResponse|JsonResponse
    {
        $this->authorizeServerOperate($request, $server);
        if ($denied = $this->denyUnlessDockerMonitoring($request)) {
            return $denied;
        }

        $data = $request->validate([
            'unit' => ['required', 'string', 'max:200'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:2000'],
        ]);

        $url = rtrim($this->executor->baseUrl(), '/').'/stream/journal?unit='
            .urlencode($data['unit']).'&lines='.((int) ($data['lines'] ?? 200));

        return $this->proxyExecutorSse($url, $server->executorSshPayload());
    }

    private function denyUnlessDockerMonitoring(Request $request): ?JsonResponse
    {
        $limits = PlanLimits::for($request->user());
        if ($limits->cannot('docker_monitoring')) {
            return response()->json([
                'error' => $limits->upgradeMessage('docker_monitoring'),
                'upgrade_required' => true,
            ], 403);
        }

        return null;
    }

    private function safeLogFilename(string $name): string
    {
        return preg_replace('/[^a-zA-Z0-9._-]+/', '_', $name) ?: 'logs.txt';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function proxyExecutorSse(string $url, array $payload): StreamedResponse
    {
        $secret = $this->executor->secret();

        return response()->stream(function () use ($url, $secret, $payload) {
            @ini_set('output_buffering', 'off');
            @ini_set('zlib.output_compression', '0');

            $res = Http::withHeaders([
                'Authorization' => 'Bearer '.$secret,
                'Accept' => 'text/event-stream',
                'Content-Type' => 'application/json',
            ])->withOptions([
                'stream' => true,
                'read_timeout' => 0,
            ])->post($url, $payload);

            $body = $res->toPsrResponse()->getBody();
            while (! $body->eof()) {
                echo $body->read(8192);
                @ob_flush();
                @flush();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function recentAlerts(Request $request): JsonResponse
    {
        $user = $request->user();

        $limit = min(50, max(1, (int) $request->query('limit', 20)));

        $alerts = InAppNotification::query()
            ->where('user_id', $user->id)
            ->whereIn('type', ['alert', 'critical'])
            ->latest()
            ->limit($limit)
            ->get()
            ->map(fn (InAppNotification $n) => [
                'id' => $n->id,
                'type' => $n->type,
                'title' => $n->title,
                'body' => $n->body,
                'link' => $n->link,
                'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at?->toIso8601String(),
            ]);

        return response()->json(['alerts' => $alerts]);
    }

    public function acknowledgeAlert(Request $request, int $alert): JsonResponse
    {
        $n = InAppNotification::query()
            ->where('user_id', $request->user()->id)
            ->where('id', $alert)
            ->whereIn('type', ['alert', 'critical'])
            ->firstOrFail();

        if ($n->read_at === null) {
            $n->forceFill(['read_at' => now()])->save();
        }

        return response()->json([
            'ok' => true,
            'id' => $n->id,
            'read_at' => $n->read_at?->toIso8601String(),
        ]);
    }

    public function acknowledgeAlerts(Request $request): JsonResponse
    {
        $updated = InAppNotification::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('type', ['alert', 'critical'])
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['ok' => true, 'acknowledged' => $updated]);
    }
}
