<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UptimeCheck;
use App\Models\UptimeCheckResult;
use App\Models\UptimeIncident;
use App\Services\Uptime\UptimeCheckHistory;
use App\Services\Uptime\UptimeCheckWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MonitoringUptimeController extends Controller
{
    public function __construct(
        private readonly UptimeCheckHistory $history,
        private readonly UptimeCheckWriter $writer,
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
                'keyword' => $check->keyword,
                'keyword_mode' => $check->keyword_mode,
                'check_ssl' => (bool) $check->check_ssl,
                'ssl_warn_days' => (int) ($check->ssl_warn_days ?? 14),
                'vantage' => $check->vantage ?: 'auto',
                'heartbeat_token' => $check->type === UptimeCheck::TYPE_HEARTBEAT ? $check->heartbeat_token : null,
                'heartbeat_url' => $check->type === UptimeCheck::TYPE_HEARTBEAT && $check->heartbeat_token
                    ? url('/api/v1/heartbeat/'.$check->heartbeat_token)
                    : null,
                'heartbeat_grace_seconds' => $check->heartbeat_grace_seconds,
                'last_heartbeat_at' => $check->last_heartbeat_at?->toIso8601String(),
                'interval_seconds' => (int) $check->interval_seconds,
                'timeout_seconds' => (int) $check->timeout_seconds,
                'failure_threshold' => (int) $check->failure_threshold,
                'recovery_threshold' => (int) $check->recovery_threshold,
                'server_id' => $check->server_id,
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

    public function incidents(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'string', 'in:open,resolved,all'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $status = $data['status'] ?? 'all';
        $limit = (int) ($data['limit'] ?? 40);

        $checkIds = $this->teamAccess($request)
            ->scopeWorkspace(UptimeCheck::query())
            ->pluck('id');

        if ($checkIds->isEmpty()) {
            return response()->json(['incidents' => []]);
        }

        $q = UptimeIncident::query()
            ->whereIn('uptime_check_id', $checkIds)
            ->with(['check:id,name,type,url,host,port,server_id', 'check.server:id,name']);

        if ($status === 'open') {
            $q->whereNull('resolved_at');
        } elseif ($status === 'resolved') {
            $q->whereNotNull('resolved_at');
        }

        $incidents = $q->orderByDesc('started_at')
            ->limit($limit)
            ->get()
            ->map(function (UptimeIncident $inc) {
                $check = $inc->check;
                $started = $inc->started_at;
                $resolved = $inc->resolved_at;
                $durationSeconds = null;
                if ($started) {
                    $end = $resolved ?? now();
                    $durationSeconds = max(0, $started->diffInSeconds($end));
                }

                return [
                    'id' => $inc->id,
                    'status' => $resolved ? 'resolved' : 'open',
                    'started_at' => $started?->toIso8601String(),
                    'resolved_at' => $resolved?->toIso8601String(),
                    'duration_seconds' => $durationSeconds,
                    'last_error_message' => $inc->last_error_message,
                    'last_latency_ms' => $inc->last_latency_ms,
                    'last_http_status' => $inc->last_http_status,
                    'check' => $check ? [
                        'id' => $check->id,
                        'name' => $check->name,
                        'type' => $check->type,
                        'target' => $this->targetLabel($check),
                        'server' => $check->server ? [
                            'id' => $check->server->id,
                            'name' => $check->server->name,
                        ] : null,
                    ] : null,
                ];
            })
            ->values()
            ->all();

        return response()->json(['incidents' => $incidents]);
    }

    public function store(Request $request): JsonResponse
    {
        $access = $this->teamAccess($request);
        abort_unless($access->canManageActiveWorkspace(), 403);

        $check = $this->writer->create($request, $access);

        return response()->json([
            'check' => $this->summary($check->load(['server:id,name,host,port', 'openIncident'])),
            'status' => 'Uptime check created.',
        ], 201);
    }

    public function update(Request $request, UptimeCheck $check): JsonResponse
    {
        $this->authorizeWorkspaceResourceManage($request, $check);
        $check = $this->writer->update($request, $this->teamAccess($request), $check);

        return response()->json([
            'check' => $this->summary($check->load(['server:id,name,host,port', 'openIncident'])),
            'status' => 'Uptime check updated.',
        ]);
    }

    public function destroy(Request $request, UptimeCheck $check): JsonResponse
    {
        $this->authorizeWorkspaceResourceManage($request, $check);
        $name = $check->name;
        $check->delete();

        return response()->json([
            'ok' => true,
            'status' => "Uptime check “{$name}” deleted.",
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(UptimeCheck $check): array
    {
        return [
            'id' => $check->id,
            'name' => $check->name,
            'type' => $check->type,
            'enabled' => (bool) $check->enabled,
            'target' => $this->targetLabel($check),
            'url' => $check->url,
            'host' => $check->host,
            'port' => $check->port,
            'expected_status' => $check->expected_status,
            'keyword' => $check->keyword,
            'keyword_mode' => $check->keyword_mode,
            'check_ssl' => (bool) $check->check_ssl,
            'ssl_warn_days' => (int) ($check->ssl_warn_days ?? 14),
            'vantage' => $check->vantage ?: 'auto',
            'heartbeat_token' => $check->type === UptimeCheck::TYPE_HEARTBEAT ? $check->heartbeat_token : null,
            'heartbeat_url' => $check->type === UptimeCheck::TYPE_HEARTBEAT && $check->heartbeat_token
                ? url('/api/v1/heartbeat/'.$check->heartbeat_token)
                : null,
            'heartbeat_grace_seconds' => $check->heartbeat_grace_seconds,
            'interval_seconds' => (int) $check->interval_seconds,
            'timeout_seconds' => (int) $check->timeout_seconds,
            'failure_threshold' => (int) $check->failure_threshold,
            'recovery_threshold' => (int) $check->recovery_threshold,
            'server_id' => $check->server_id,
            'server' => $check->server ? [
                'id' => $check->server->id,
                'name' => $check->server->name,
                'host' => $check->server->host,
                'port' => $check->server->port,
            ] : null,
            'open_incident' => $check->openIncident ? [
                'started_at' => $check->openIncident->started_at?->toIso8601String(),
            ] : null,
        ];
    }

    private function targetLabel(UptimeCheck $check): string
    {
        if ($check->type === UptimeCheck::TYPE_HEARTBEAT) {
            return 'heartbeat';
        }

        if ($check->type === UptimeCheck::TYPE_HTTP) {
            return (string) ($check->url ?? '');
        }

        return trim((string) $check->host).':'.(int) $check->port;
    }
}
