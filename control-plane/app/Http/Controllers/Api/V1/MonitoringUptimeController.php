<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UptimeCheck;
use App\Models\UptimeCheckResult;
use App\Services\Uptime\UptimeCheckHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MonitoringUptimeController extends Controller
{
    public function __construct(
        private readonly UptimeCheckHistory $history,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $checks = $this->teamAccess($request)
            ->scopeWorkspace(UptimeCheck::query())
            ->with(['server:id,name,host,port', 'openIncident'])
            ->orderBy('enabled', 'desc')
            ->orderBy('name')
            ->get();

        $latestByCheck = collect();
        if ($checks->isNotEmpty()) {
            $ids = $checks->pluck('id')->all();
            $latestByCheck = UptimeCheckResult::query()
                ->whereIn('uptime_check_id', $ids)
                ->whereIn('id', function ($q) use ($ids): void {
                    $q->selectRaw('MAX(id)')
                        ->from('uptime_check_results')
                        ->whereIn('uptime_check_id', $ids)
                        ->groupBy('uptime_check_id');
                })
                ->get()
                ->keyBy('uptime_check_id');
        }

        $items = $checks->map(function (UptimeCheck $check) use ($latestByCheck) {
            /** @var UptimeCheckResult|null $latest */
            $latest = $latestByCheck->get($check->id);

            return [
                'id' => $check->id,
                'name' => $check->name,
                'type' => $check->type,
                'enabled' => (bool) $check->enabled,
                'target' => $this->targetLabel($check),
                'interval_seconds' => (int) $check->interval_seconds,
                'server' => $check->server ? [
                    'id' => $check->server->id,
                    'name' => $check->server->name,
                    'host' => $check->server->host,
                    'port' => $check->server->port,
                ] : null,
                'latest' => $latest ? [
                    'status' => $latest->status,
                    'latency_ms' => $latest->latency_ms,
                    'http_status' => $latest->http_status,
                    'checked_at' => $latest->checked_at?->toIso8601String(),
                ] : null,
                'open_incident' => $check->openIncident ? [
                    'started_at' => $check->openIncident->started_at?->toIso8601String(),
                ] : null,
            ];
        });

        return response()->json(['checks' => $items]);
    }

    public function show(Request $request, UptimeCheck $check): JsonResponse
    {
        $this->authorizeWorkspaceResourceView($request, $check);

        $check->load(['server:id,name,host,port', 'project:id,name', 'openIncident']);

        $recentResults = UptimeCheckResult::query()
            ->where('uptime_check_id', $check->id)
            ->orderByDesc('checked_at')
            ->limit(30)
            ->get(['status', 'latency_ms', 'http_status', 'error_message', 'checked_at'])
            ->map(fn (UptimeCheckResult $r) => [
                'status' => $r->status,
                'latency_ms' => $r->latency_ms,
                'http_status' => $r->http_status,
                'error_message' => $r->error_message,
                'checked_at' => $r->checked_at?->toIso8601String(),
            ]);

        return response()->json([
            'check' => [
                'id' => $check->id,
                'name' => $check->name,
                'type' => $check->type,
                'enabled' => (bool) $check->enabled,
                'target' => $this->targetLabel($check),
                'url' => $check->url,
                'host' => $check->host,
                'port' => $check->port,
                'expected_status' => $check->expected_status,
                'interval_seconds' => (int) $check->interval_seconds,
                'timeout_seconds' => (int) $check->timeout_seconds,
                'server' => $check->server ? [
                    'id' => $check->server->id,
                    'name' => $check->server->name,
                    'host' => $check->server->host,
                    'port' => $check->server->port,
                ] : null,
                'project' => $check->project ? [
                    'id' => $check->project->id,
                    'name' => $check->project->name,
                ] : null,
                'open_incident' => $check->openIncident ? [
                    'started_at' => $check->openIncident->started_at?->toIso8601String(),
                    'last_error_message' => $check->openIncident->last_error_message,
                ] : null,
            ],
            'history_24h' => $this->history->historyBucketsForCheck($check->id, 24, 30),
            'latency_24h' => $this->history->latencyBucketsForCheck($check->id, 24, 30),
            'recent_results' => $recentResults,
        ]);
    }

    private function targetLabel(UptimeCheck $check): string
    {
        if ($check->type === UptimeCheck::TYPE_HTTP) {
            return (string) ($check->url ?? '');
        }

        return trim((string) $check->host).':'.(int) $check->port;
    }
}
