<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Models\UptimeCheck;
use App\Models\UptimeIncident;
use App\Models\UptimeCheckResult;
use App\Rules\PublicEndpoint;
use Illuminate\Http\Request;

class UptimeChecksController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $checks = UptimeCheck::query()
            ->where('user_id', $user->id)
            ->with(['server:id,name', 'project:id,name', 'openIncident'])
            ->orderBy('enabled', 'desc')
            ->orderBy('name')
            ->paginate(50);

        return view('uptime.index', [
            'checks' => $checks,
        ]);
    }

    public function create(Request $request)
    {
        $user = $request->user();
        $servers = \App\Models\Server::query()
            ->where('user_id', $user->id)
            ->orderBy('name')
            ->get(['id', 'name', 'host', 'port']);

        return view('uptime.create', [
            'servers' => $servers,
            'type' => (string) $request->query('type', UptimeCheck::TYPE_HTTP),
            'serverId' => (int) $request->query('server', 0),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:128'],
            'type' => ['required', 'in:http,tcp'],
            'server_id' => ['nullable', 'integer'],

            'url' => ['nullable', 'string', 'max:2000', new PublicEndpoint()],
            'expected_status' => ['nullable', 'integer', 'min:100', 'max:599'],

            'host' => ['nullable', 'string', 'max:255', new PublicEndpoint()],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],

            'interval_seconds' => ['nullable', 'integer', 'min:30', 'max:3600'],
            'timeout_seconds' => ['nullable', 'integer', 'min:2', 'max:60'],
            'failure_threshold' => ['nullable', 'integer', 'min:1', 'max:20'],
            'recovery_threshold' => ['nullable', 'integer', 'min:1', 'max:20'],
            'enabled' => ['nullable', 'boolean'],
        ]);

        $server = null;
        $serverId = (int) ($data['server_id'] ?? 0);
        if ($serverId) {
            $server = Server::query()->where('id', $serverId)->where('user_id', $user->id)->firstOrFail();
        }

        if ($data['type'] === UptimeCheck::TYPE_HTTP) {
            if (empty($data['url'])) {
                return back()->withErrors(['url' => 'URL is required for HTTP checks.'])->withInput();
            }
        } else {
            if (empty($data['host']) || empty($data['port'])) {
                return back()->withErrors(['host' => 'Host and port are required for TCP checks.'])->withInput();
            }

            // Reduce “port scanning” style misuse: if not tied to a managed server,
            // only allow common web ports.
            if (! $server && ! in_array((int) $data['port'], [80, 443], true)) {
                return back()->withErrors(['port' => 'For safety, TCP checks must use port 80 or 443 unless attached to a server.'])->withInput();
            }

            // If attached to a server, require exact match to prevent checking arbitrary hosts/ports.
            if ($server) {
                if (trim((string) $data['host']) !== trim((string) $server->host) || (int) $data['port'] !== (int) $server->port) {
                    return back()->withErrors(['host' => 'Host/port must match the selected server.'])->withInput();
                }
            }
        }

        UptimeCheck::create([
            'user_id' => $user->id,
            'team_id' => $user->current_team_id,
            'server_id' => $server?->id,
            'project_id' => null,
            'name' => $data['name'],
            'enabled' => (bool) ($data['enabled'] ?? true),
            'type' => $data['type'],
            'url' => $data['type'] === UptimeCheck::TYPE_HTTP ? $data['url'] : null,
            'expected_status' => $data['type'] === UptimeCheck::TYPE_HTTP ? ($data['expected_status'] ?? 200) : null,
            'host' => $data['type'] === UptimeCheck::TYPE_TCP ? $data['host'] : null,
            'port' => $data['type'] === UptimeCheck::TYPE_TCP ? $data['port'] : null,
            'interval_seconds' => (int) ($data['interval_seconds'] ?? 60),
            'timeout_seconds' => (int) ($data['timeout_seconds'] ?? 10),
            'failure_threshold' => (int) ($data['failure_threshold'] ?? 3),
            'recovery_threshold' => (int) ($data['recovery_threshold'] ?? 1),
        ]);

        return redirect()->route('uptime.index')->with('status', 'Uptime check created.');
    }

    public function show(Request $request, UptimeCheck $check)
    {
        abort_if($check->user_id !== $request->user()->id, 404);

        $results = UptimeCheckResult::query()
            ->where('uptime_check_id', $check->id)
            ->orderByDesc('checked_at')
            ->paginate(50)
            ->withQueryString();

        $history24h = $this->historyBucketsForCheck($check->id, 24, 30);
        $latency24h = $this->latencyBucketsForCheck($check->id, 24, 30);

        $incidents = UptimeIncident::query()
            ->where('uptime_check_id', $check->id)
            ->orderByDesc('started_at')
            ->limit(50)
            ->get();

        return view('uptime.show', [
            'check' => $check->load(['server:id,name,host,port', 'project:id,name', 'openIncident']),
            'results' => $results,
            'history24h' => $history24h,
            'latency24h' => $latency24h,
            'incidents' => $incidents,
        ]);
    }

    private function historyBucketsForCheck(int $checkId, int $hours, int $bucketMinutes): array
    {
        $since = now()->subHours($hours);
        $bucketCount = (int) ceil(($hours * 60) / $bucketMinutes);

        $buckets = array_fill(0, $bucketCount, 'unknown'); // up | down | unknown

        $results = UptimeCheckResult::query()
            ->where('uptime_check_id', $checkId)
            ->where('checked_at', '>=', $since)
            ->orderBy('checked_at')
            ->get(['status', 'checked_at']);

        foreach ($results as $r) {
            $minsFromStart = $since->diffInMinutes($r->checked_at, false);
            if ($minsFromStart < 0) {
                continue;
            }
            $idx = (int) floor($minsFromStart / $bucketMinutes);
            if ($idx < 0 || $idx >= $bucketCount) {
                continue;
            }

            // down dominates
            if ($r->status === 'down') {
                $buckets[$idx] = 'down';
            } elseif ($buckets[$idx] !== 'down') {
                $buckets[$idx] = 'up';
            }
        }

        return [
            'since' => $since->toIso8601String(),
            'bucket_minutes' => $bucketMinutes,
            'buckets' => $buckets,
        ];
    }

    private function latencyBucketsForCheck(int $checkId, int $hours, int $bucketMinutes): array
    {
        $since = now()->subHours($hours);
        $bucketCount = (int) ceil(($hours * 60) / $bucketMinutes);

        // null means unknown/no data in that bucket
        $sum = array_fill(0, $bucketCount, 0.0);
        $cnt = array_fill(0, $bucketCount, 0);

        $results = UptimeCheckResult::query()
            ->where('uptime_check_id', $checkId)
            ->where('checked_at', '>=', $since)
            ->whereNotNull('latency_ms')
            ->orderBy('checked_at')
            ->get(['status', 'latency_ms', 'checked_at']);

        foreach ($results as $r) {
            // Only chart latency for successful checks (otherwise it’s misleading)
            if (($r->status ?? null) !== 'up') {
                continue;
            }
            $minsFromStart = $since->diffInMinutes($r->checked_at, false);
            if ($minsFromStart < 0) {
                continue;
            }
            $idx = (int) floor($minsFromStart / $bucketMinutes);
            if ($idx < 0 || $idx >= $bucketCount) {
                continue;
            }

            $sum[$idx] += (float) $r->latency_ms;
            $cnt[$idx] += 1;
        }

        $buckets = [];
        for ($i = 0; $i < $bucketCount; $i++) {
            $buckets[] = $cnt[$i] > 0 ? round($sum[$i] / $cnt[$i], 1) : null;
        }

        return [
            'since' => $since->toIso8601String(),
            'bucket_minutes' => $bucketMinutes,
            'buckets' => $buckets,
        ];
    }
}

