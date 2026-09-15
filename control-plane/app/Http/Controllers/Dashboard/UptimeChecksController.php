<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Models\StatusPage;
use App\Models\UptimeCheck;
use App\Models\UptimeIncident;
use App\Models\UptimeCheckResult;
use App\Rules\PublicEndpoint;
use App\Services\PlanLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UptimeChecksController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $limits = PlanLimits::for($user);
        $canStatusPages = $limits->can('status_pages');
        $tab = (string) $request->query('tab', 'checks');
        if (! in_array($tab, ['checks', 'pages'], true)) {
            $tab = 'checks';
        }
        // Pages tab is plan-gated; fall back to checks if locked.
        if ($tab === 'pages' && ! $canStatusPages) {
            $tab = 'checks';
        }

        $checks = $this->teamAccess($request)
            ->scopeWorkspace(UptimeCheck::query())
            ->with(['server:id,name', 'project:id,name', 'openIncident'])
            ->orderBy('enabled', 'desc')
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString();

        $pages = null;
        if ($canStatusPages) {
            $pages = $this->teamAccess($request)
                ->scopeWorkspace(StatusPage::query())
                ->latest('id')
                ->paginate(15, ['*'], 'pages_page')
                ->withQueryString();
        }

        return view('uptime.index', [
            'checks' => $checks,
            'pages' => $pages,
            'tab' => $tab,
            'canStatusPages' => $canStatusPages,
            'statusPagesRequiredPlan' => $limits->requiredPlanFor('status_pages'),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        abort_unless($this->teamAccess($request)->canManageActiveWorkspace(), 403);

        $servers = $this->teamAccess($request)
            ->serversQuery()
            ->orderBy('name')
            ->get(['id', 'name', 'host', 'port']);

        return view('uptime.create', [
            'servers' => $servers,
            'type' => (string) $request->query('type', UptimeCheck::TYPE_HTTP),
            'serverId' => (int) $request->query('server', 0),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->teamAccess($request)->canManageActiveWorkspace(), 403);

        $user = $request->user();
        $data = $this->validatedUptimeData($request);
        $server = $this->resolveServer($request, $data);
        $this->assertTargetRules($data, $server);

        UptimeCheck::create($this->payloadFromValidated($user, $data, $server));

        return redirect()->route('uptime.index')->with('status', 'Uptime check created.');
    }

    public function show(Request $request, UptimeCheck $check): View
    {
        $this->authorizeWorkspaceResourceView($request, $check);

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

    public function edit(Request $request, UptimeCheck $check): View
    {
        $this->authorizeWorkspaceResourceManage($request, $check);

        $servers = $this->teamAccess($request)
            ->serversQuery()
            ->orderBy('name')
            ->get(['id', 'name', 'host', 'port']);

        return view('uptime.edit', [
            'check' => $check,
            'servers' => $servers,
        ]);
    }

    public function update(Request $request, UptimeCheck $check): RedirectResponse
    {
        $this->authorizeWorkspaceResourceManage($request, $check);

        $data = $this->validatedUptimeData($request);
        $server = $this->resolveServer($request, $data);
        $this->assertTargetRules($data, $server);

        $check->update($this->payloadFromValidated($request->user(), $data, $server));

        return redirect()
            ->route('uptime.show', $check)
            ->with('status', 'Uptime check updated.');
    }

    public function destroy(Request $request, UptimeCheck $check): RedirectResponse
    {
        $this->authorizeWorkspaceResourceManage($request, $check);

        $name = $check->name;
        $check->delete();

        return redirect()
            ->route('uptime.index')
            ->with('status', "Uptime check “{$name}” deleted.");
    }

    /** @return array<string, mixed> */
    private function validatedUptimeData(Request $request): array
    {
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

        $data['enabled'] = $request->boolean('enabled');

        return $data;
    }

    private function resolveServer(Request $request, array $data): ?Server
    {
        $serverId = (int) ($data['server_id'] ?? 0);
        if (! $serverId) {
            return null;
        }

        return $this->teamAccess($request)
            ->serversQuery()
            ->where('id', $serverId)
            ->firstOrFail();
    }

    /** @throws ValidationException */
    private function assertTargetRules(array $data, ?Server $server): void
    {
        if ($data['type'] === UptimeCheck::TYPE_HTTP) {
            if (empty($data['url'])) {
                throw ValidationException::withMessages(['url' => 'URL is required for HTTP checks.']);
            }

            return;
        }

        if (empty($data['host']) || empty($data['port'])) {
            throw ValidationException::withMessages(['host' => 'Host and port are required for TCP checks.']);
        }

        if (! $server && ! in_array((int) $data['port'], [80, 443], true)) {
            throw ValidationException::withMessages([
                'port' => 'For safety, TCP checks must use port 80 or 443 unless attached to a server.',
            ]);
        }

        if ($server) {
            if (trim((string) $data['host']) !== trim((string) $server->host)
                || (int) $data['port'] !== (int) $server->port) {
                throw ValidationException::withMessages([
                    'host' => 'Host/port must match the selected server.',
                ]);
            }
        }
    }

    /** @return array<string, mixed> */
    private function payloadFromValidated(\App\Models\User $user, array $data, ?Server $server): array
    {
        return [
            'user_id' => $user->id,
            'team_id' => $user->current_team_id,
            'server_id' => $server?->id,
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
        ];
    }

    private function historyBucketsForCheck(int $checkId, int $hours, int $bucketMinutes): array
    {
        $since = now()->subHours($hours);
        $bucketCount = (int) ceil(($hours * 60) / $bucketMinutes);

        $buckets = array_fill(0, $bucketCount, 'unknown');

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

        $sum = array_fill(0, $bucketCount, 0.0);
        $cnt = array_fill(0, $bucketCount, 0);

        $results = UptimeCheckResult::query()
            ->where('uptime_check_id', $checkId)
            ->where('checked_at', '>=', $since)
            ->whereNotNull('latency_ms')
            ->orderBy('checked_at')
            ->get(['status', 'latency_ms', 'checked_at']);

        foreach ($results as $r) {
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
