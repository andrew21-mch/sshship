<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreServerRequest;
use App\Models\AuditLog;
use App\Http\Requests\UpdateServerRequest;
use App\Models\Deployment;
use App\Models\Server;
use App\Models\ServerMetric;
use App\Models\UptimeCheck;
use App\Services\PlanLimits;
use App\Services\ServerQuickCommandService;
use App\Services\ServerResetService;
use App\Services\ServerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Collection;

class ServerWebController extends Controller
{
    public function __construct(
        private readonly ServerService $servers,
        private readonly ServerQuickCommandService $quickCommands,
        private readonly ServerResetService $resetService,
    ) {}

    public function index(Request $request)
    {
        $items = Server::query()
            ->where('user_id', $request->user()->id)
            ->orderBy('name')
            ->paginate(15);

        return view('servers.index', [
            'title' => 'Servers',
            'servers' => $items,
        ]);
    }

    public function show(Request $request, Server $server)
    {
        abort_if($server->user_id !== $request->user()->id, 404);

        $server->load(['projects' => fn ($q) => $q->with('deployments', fn ($q) => $q->latest('id')->limit(1))->orderBy('name')]);

        // Last 60 metric samples (1 hour at 1/min)
        $metrics = ServerMetric::where('server_id', $server->id)
            ->orderByDesc('recorded_at')
            ->limit(60)
            ->get()
            ->reverse()
            ->values();

        $latestMetric = $metrics->last();

        $timeline = $this->buildServerTimeline($server, $metrics);

        return view('servers.show', [
            'title'             => $server->name,
            'server'            => $server,
            'metrics'           => $metrics,
            'latestMetric'      => $latestMetric,
            'quickCommandItems' => $this->quickCommands->actionSummaries(),
            'timeline'          => $timeline,
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, array{ts:\Carbon\CarbonInterface,type:string,title:string,meta:array,href:?string}>
     */
    private function buildServerTimeline(Server $server, Collection $metrics): Collection
    {
        // Deployments on this server
        $deploymentIds = Deployment::query()
            ->where('server_id', $server->id)
            ->latest('id')
            ->limit(50)
            ->pluck('id');

        $audit = AuditLog::query()
            ->where(function ($q) use ($server, $deploymentIds) {
                $q->where(function ($q) use ($server) {
                    $q->where('auditable_type', Server::class)->where('auditable_id', $server->id);
                });

                if ($deploymentIds->isNotEmpty()) {
                    $q->orWhere(function ($q) use ($deploymentIds) {
                        $q->where('auditable_type', Deployment::class)->whereIn('auditable_id', $deploymentIds);
                    });
                }
            })
            ->latest('created_at')
            ->limit(80)
            ->get();

        $items = collect();

        foreach ($audit as $row) {
            $href = null;
            if ($row->auditable_type === Deployment::class && $row->auditable_id) {
                try {
                    $href = route('deployments.show', $row->auditable_id);
                } catch (\Throwable) {}
            }

            $items->push([
                'ts' => $row->created_at,
                'type' => str_starts_with($row->event, 'deploy.') ? 'deploy' : (str_starts_with($row->event, 'server.alert_') ? 'alert' : 'server'),
                'title' => match ($row->event) {
                    'deploy.started' => 'Deployment started',
                    'deploy.success' => 'Deployment succeeded',
                    'deploy.failed' => 'Deployment failed',
                    'server.alert_triggered' => 'Alert triggered',
                    'server.alert_recovered' => 'Alert recovered',
                    'server.ssh_tested' => 'SSH tested',
                    default => $row->event,
                },
                'meta' => $row->meta ?? [],
                'href' => $href,
            ]);
        }

        // Uptime incidents tied to this server
        $checks = UptimeCheck::query()
            ->where('server_id', $server->id)
            ->with(['incidents' => fn ($q) => $q->latest('started_at')->limit(10)])
            ->get();

        foreach ($checks as $check) {
            foreach ($check->incidents as $incident) {
                $items->push([
                    'ts' => $incident->started_at,
                    'type' => 'uptime',
                    'title' => 'Uptime incident started',
                    'meta' => [
                        'check_name' => $check->name,
                        'status' => $incident->status,
                        'error' => $incident->last_error_message,
                        'http_status' => $incident->last_http_status,
                        'latency_ms' => $incident->last_latency_ms,
                        'resolved_at' => $incident->resolved_at,
                    ],
                    'href' => route('uptime.show', $check),
                ]);

                if ($incident->resolved_at) {
                    $items->push([
                        'ts' => $incident->resolved_at,
                        'type' => 'uptime',
                        'title' => 'Uptime incident resolved',
                        'meta' => [
                            'check_name' => $check->name,
                        ],
                        'href' => route('uptime.show', $check),
                    ]);
                }
            }
        }

        // Metric spike markers (last hour)
        foreach ($metrics as $m) {
            $cpu = (float) ($m->cpu_percent ?? 0);
            $ram = $m->ramPercent();
            $disk = $m->diskPercent();

            if ($cpu >= 90 || $ram >= 90 || $disk >= 90) {
                $top = collect([
                    ['k' => 'CPU', 'v' => $cpu],
                    ['k' => 'RAM', 'v' => $ram],
                    ['k' => 'Disk', 'v' => $disk],
                ])->sortByDesc('v')->first();

                $items->push([
                    'ts' => $m->recorded_at,
                    'type' => 'metrics',
                    'title' => "{$top['k']} high (".round($top['v'], 1)."%)",
                    'meta' => [
                        'cpu' => round($cpu, 1),
                        'ram' => round($ram, 1),
                        'disk' => round($disk, 1),
                        'load' => $m->load_avg,
                    ],
                    'href' => null,
                ]);
            }
        }

        return $items
            ->filter(fn ($i) => filled($i['ts']))
            ->sortByDesc('ts')
            ->take(60)
            ->values();
    }

    public function metricsJson(Request $request, Server $server): JsonResponse
    {
        abort_if($server->user_id !== $request->user()->id, 404);

        $metrics = ServerMetric::where('server_id', $server->id)
            ->orderByDesc('recorded_at')
            ->limit(60)
            ->get()
            ->reverse()
            ->values()
            ->map(fn ($m) => [
                'ts'            => $m->recorded_at->toIso8601String(),
                'cpu'           => round($m->cpu_percent ?? 0, 1),
                'ram_pct'       => $m->ramPercent(),
                'disk_pct'      => $m->diskPercent(),
                'ram_used_mb'   => $m->ram_used_mb,
                'ram_total_mb'  => $m->ram_total_mb,
                'swap_used_mb'  => $m->swap_used_mb,
                'swap_total_mb' => $m->swap_total_mb,
                'disk_used_gb'  => $m->disk_used_gb,
                'disk_total_gb' => $m->disk_total_gb,
                'inode_pct'     => $m->inode_used_percent,
                'load'          => $m->load_avg,
            ]);

        return response()->json($metrics);
    }

    public function collectMetrics(Request $request, Server $server): JsonResponse
    {
        abort_if($server->user_id !== $request->user()->id, 404);

        try {
            $script = <<<'BASH'
set -euo pipefail
CPU_IDLE=$(awk '/^cpu /{idle=$5; total=0; for(i=2;i<=NF;i++) total+=$i; printf "%.1f", idle/total*100}' /proc/stat)
CPU=$(awk "BEGIN{printf \"%.1f\", 100 - $CPU_IDLE}")
RAM_USED=$(free -m | awk '/^Mem:/{print $3}')
RAM_TOTAL=$(free -m | awk '/^Mem:/{print $2}')
DISK_USED=$(df -BG / | awk 'NR==2{gsub("G",""); print $3}')
DISK_TOTAL=$(df -BG / | awk 'NR==2{gsub("G",""); print $2}')
LOAD=$(awk '{print $1" "$2" "$3}' /proc/loadavg)
echo "CPU=$CPU"
echo "RAM_USED=$RAM_USED"
echo "RAM_TOTAL=$RAM_TOTAL"
echo "DISK_USED=$DISK_USED"
echo "DISK_TOTAL=$DISK_TOTAL"
echo "LOAD=$LOAD"
BASH;

            $result = $this->servers->execScript($server, $script);

            if (! $result['ok']) {
                return response()->json(['ok' => false, 'message' => $result['message'] ?? 'Script failed.'], 422);
            }

            $data = [];
            foreach (explode("\n", trim($result['output'])) as $line) {
                if (! str_contains($line, '=')) {
                    continue;
                }
                [$key, $val] = array_pad(explode('=', $line, 2), 2, '');
                $data[trim($key)] = trim($val);
            }

            $metric = \App\Models\ServerMetric::create([
                'server_id'     => $server->id,
                'cpu_percent'   => is_numeric($data['CPU']        ?? null) ? (float) $data['CPU']        : null,
                'ram_used_mb'   => is_numeric($data['RAM_USED']   ?? null) ? (float) $data['RAM_USED']   : null,
                'ram_total_mb'  => is_numeric($data['RAM_TOTAL']  ?? null) ? (float) $data['RAM_TOTAL']  : null,
                'disk_used_gb'  => is_numeric($data['DISK_USED']  ?? null) ? (float) $data['DISK_USED']  : null,
                'disk_total_gb' => is_numeric($data['DISK_TOTAL'] ?? null) ? (float) $data['DISK_TOTAL'] : null,
                'load_avg'      => $data['LOAD'] ?? null,
                'recorded_at'   => now(),
            ]);

            return response()->json([
                'ok'       => true,
                'cpu'      => round($metric->cpu_percent ?? 0, 1),
                'ram_pct'  => $metric->ramPercent(),
                'disk_pct' => $metric->diskPercent(),
                'ram_used_mb'   => $metric->ram_used_mb,
                'ram_total_mb'  => $metric->ram_total_mb,
                'disk_used_gb'  => $metric->disk_used_gb,
                'disk_total_gb' => $metric->disk_total_gb,
                'load'     => $metric->load_avg,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function create(Request $request)
    {
        $limits = PlanLimits::for($request->user());

        if (! $limits->canAddServer()) {
            return redirect()->route('servers.index')
                ->with('plan_error', "You've reached the {$limits->maxServers()}-server limit on the {$limits->planLabel()} plan. Upgrade to add more servers.");
        }

        return view('servers.create', [
            'title' => 'Add server',
        ]);
    }

    public function store(StoreServerRequest $request)
    {
        $limits = PlanLimits::for($request->user());

        if (! $limits->canAddServer()) {
            return back()->with('plan_error', "You've reached the {$limits->maxServers()}-server limit on the {$limits->planLabel()} plan.");
        }

        $server = $this->servers->create($request->user(), $request->validated());

        return redirect()
            ->route('servers.index')
            ->with('status', 'Server "'.$server->name.'" created.');
    }

    public function edit(Request $request, Server $server)
    {
        abort_if($server->user_id !== $request->user()->id, 404);

        return view('servers.edit', [
            'title' => 'Edit server',
            'server' => $server,
        ]);
    }

    public function update(UpdateServerRequest $request, Server $server)
    {
        abort_if($server->user_id !== $request->user()->id, 404);

        $this->servers->update($server, $request->validated());

        return redirect()
            ->route('servers.index')
            ->with('status', 'Server updated.');
    }

    public function testSsh(Request $request, Server $server): \Illuminate\Http\JsonResponse
    {
        abort_if($server->user_id !== $request->user()->id, 404);

        $result = $this->servers->testSsh($server);

        AuditLog::record('server.ssh_tested', $server, [
            'ok'  => (bool) ($result['ok'] ?? false),
            'via' => 'dashboard',
        ], $request->user());

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function quickCommand(Request $request, Server $server): JsonResponse
    {
        abort_if($server->user_id !== $request->user()->id, 404);

        $keys = array_keys(config('server_quick_commands.actions', []));
        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in($keys)],
        ]);

        $result = $this->quickCommands->run($server, $validated['action']);

        AuditLog::record('server.quick_command', $server, [
            'action' => $validated['action'],
            'ok'     => (bool) ($result['ok'] ?? false),
        ], $request->user());

        return response()->json([
            'ok'      => $result['ok'],
            'output'  => $result['output'] ?? '',
            'message' => $result['message'] ?? null,
            'action'  => $validated['action'],
        ], $result['ok'] ? 200 : 422);
    }

    public function reset(Request $request, Server $server)
    {
        abort_if($server->user_id !== $request->user()->id, 404);

        return view('servers.reset', [
            'title'        => 'Reset & maintenance',
            'server'       => $server,
            'resetActions' => $this->resetService->actionSummaries(),
        ]);
    }

    public function resetRun(Request $request, Server $server): RedirectResponse
    {
        abort_if($server->user_id !== $request->user()->id, 404);

        $keys = array_keys(config('server_reset.actions', []));
        $validated = $request->validate([
            'action'       => ['required', 'string', Rule::in($keys)],
            'confirmation' => ['nullable', 'string', 'max:255'],
        ]);

        $action = $validated['action'];
        if ($this->resetService->requiresConfirmation($action)) {
            $confirm = strtolower(trim((string) ($validated['confirmation'] ?? '')));
            $expected = strtolower(trim($server->name));
            if ($confirm === '' || strlen($confirm) !== strlen($expected) || ! hash_equals($expected, $confirm)) {
                return redirect()
                    ->back()
                    ->withInput()
                    ->withErrors(['confirmation' => 'Type the server name exactly as shown to confirm this action.']);
            }
        }

        $result = $this->resetService->run($server, $action);

        AuditLog::record('server.reset_action', $server, [
            'action' => $action,
            'ok'     => (bool) ($result['ok'] ?? false),
        ], $request->user());

        $output = (string) ($result['output'] ?? '');
        if (strlen($output) > 32000) {
            $output = substr($output, 0, 32000)."\n… (truncated)";
        }

        return redirect()
            ->route('servers.reset', $server)
            ->with($result['ok'] ? 'status' : 'error', $result['ok']
                ? 'Command finished. See output below.'
                : ($result['message'] ?? 'Command failed.'))
            ->with('reset_output', $output)
            ->with('reset_action', $action);
    }

    public function destroy(Request $request, Server $server)
    {
        abort_if($server->user_id !== $request->user()->id, 404);

        $server->delete();

        return redirect()
            ->route('servers.index')
            ->with('status', 'Server deleted.');
    }
}

