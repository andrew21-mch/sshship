<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InAppNotification;
use App\Models\Server;
use App\Models\ServerMetric;
use App\Services\PlanLimits;
use App\Services\ServerMetricsTimeseries;
use App\Services\ServerRuntimeInspect;
use App\Support\LatestServerMetricQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MonitoringController extends Controller
{
    public function __construct(
        private readonly ServerMetricsTimeseries $timeseries,
        private readonly ServerRuntimeInspect $runtime,
    ) {}

    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();
        $limits = PlanLimits::for($user);
        $metricsEnabled = $limits->can('metrics');

        $servers = $this->teamAccess($request)
            ->serversQuery()
            ->orderBy('name')
            ->get(['id', 'public_id', 'name', 'host', 'port']);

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
            'servers' => $items,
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
}
