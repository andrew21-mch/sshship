<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\LogAlertRule;
use App\Models\Server;
use App\Models\ServerAlertRule;
use App\Models\ServerMetric;
use App\Models\ServerSystemdWatch;
use App\Services\PlanLimits;
use App\Services\ServerMonitoringSetupService;
use App\Services\ServerService;
use App\Support\ServerMetricsScript;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Observatory monitoring configuration: alert rules, systemd watches,
 * log-pattern alerts, collect-now, and setup suggestions/apply.
 */
class ServerMonitoringConfigController extends Controller
{
    public function __construct(
        private readonly ServerMonitoringSetupService $setup,
        private readonly ServerService $servers,
    ) {}

    public function alertRulesIndex(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);
        $this->requireFeature($request, 'alerts');

        $rules = $server->alertRules()->orderBy('id')->get()->map(fn (ServerAlertRule $rule) => $this->alertRulePayload($rule));

        return response()->json(['data' => $rules]);
    }

    public function alertRulesStore(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerManage($request, $server);
        $this->requireFeature($request, 'alerts');

        $data = $request->validate([
            'kind' => ['nullable', 'in:threshold,rate_of_change'],
            'metric' => ['required', 'in:cpu,ram,disk,cpu_iowait,cpu_steal,net_rx,net_tx,disk_read,disk_write'],
            'operator' => ['required', 'in:gt,lt'],
            'threshold' => ['required', 'numeric', 'min:1', 'max:99'],
            'threshold_value' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'cooldown_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'window_minutes' => ['nullable', 'integer', 'min:1', 'max:120'],
            'breach_count' => ['nullable', 'integer', 'min:1', 'max:120'],
            'roc_minutes' => ['nullable', 'integer', 'min:2', 'max:240'],
            'roc_threshold' => ['nullable', 'numeric', 'min:0.1', 'max:99'],
            'notify_recovery' => ['sometimes', 'boolean'],
            'notify_email' => ['sometimes', 'boolean'],
            'notify_slack' => ['sometimes', 'boolean'],
            'notify_discord' => ['sometimes', 'boolean'],
        ]);

        $kind = $data['kind'] ?? 'threshold';
        $window = (int) ($data['window_minutes'] ?? 1);
        $breaches = (int) ($data['breach_count'] ?? 1);
        if ($breaches > $window) {
            $breaches = $window;
        }

        $unit = in_array($data['metric'], ['net_rx', 'net_tx', 'disk_read', 'disk_write'], true) ? 'kbps' : '%';

        $rule = $server->alertRules()->create([
            'kind' => $kind,
            'metric' => $data['metric'],
            'operator' => $data['operator'],
            'threshold' => $data['threshold'],
            'threshold_value' => $data['threshold_value'] ?? $data['threshold'],
            'threshold_unit' => $unit,
            'cooldown_minutes' => $data['cooldown_minutes'],
            'window_minutes' => $window,
            'breach_count' => $breaches,
            'roc_minutes' => $data['roc_minutes'] ?? null,
            'roc_threshold' => $data['roc_threshold'] ?? null,
            'notify_recovery' => array_key_exists('notify_recovery', $data) ? (bool) $data['notify_recovery'] : true,
            'notify_email' => array_key_exists('notify_email', $data) ? (bool) $data['notify_email'] : true,
            'notify_slack' => array_key_exists('notify_slack', $data) ? (bool) $data['notify_slack'] : false,
            'notify_discord' => array_key_exists('notify_discord', $data) ? (bool) $data['notify_discord'] : false,
            'enabled' => true,
        ]);

        return response()->json(['data' => $this->alertRulePayload($rule->fresh())], 201);
    }

    public function alertRulesToggle(Request $request, Server $server, ServerAlertRule $rule): JsonResponse
    {
        $this->authorizeServerManage($request, $server);
        $this->requireFeature($request, 'alerts');
        abort_if((int) $rule->server_id !== (int) $server->id, 404);

        $rule->update(['enabled' => ! $rule->enabled]);

        return response()->json(['data' => $this->alertRulePayload($rule->fresh())]);
    }

    public function alertRulesDestroy(Request $request, Server $server, ServerAlertRule $rule): JsonResponse
    {
        $this->authorizeServerManage($request, $server);
        $this->requireFeature($request, 'alerts');
        abort_if((int) $rule->server_id !== (int) $server->id, 404);

        $rule->delete();

        return response()->json(['ok' => true]);
    }

    public function systemdWatchesIndex(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);
        $this->requireAnyFeature($request, ['metrics', 'docker_monitoring', 'alerts']);

        $watches = $server->systemdWatches()->orderBy('unit')->get()->map(fn (ServerSystemdWatch $w) => $this->watchPayload($w));

        return response()->json(['data' => $watches]);
    }

    public function systemdWatchesStore(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerManage($request, $server);
        $this->requireAnyFeature($request, ['metrics', 'docker_monitoring', 'alerts']);

        $data = $request->validate([
            'unit' => ['required', 'string', 'max:180'],
        ]);

        $unit = ServerSystemdWatch::normalizeUnit($data['unit']);
        if ($unit === '' || strlen($unit) > 200) {
            return response()->json([
                'message' => 'Enter a valid systemd unit name (e.g. nginx or mysql.service).',
                'errors' => ['unit' => ['Enter a valid systemd unit name (e.g. nginx or mysql.service).']],
            ], 422);
        }

        $existing = ServerSystemdWatch::query()
            ->where('server_id', $server->id)
            ->where('unit', $unit)
            ->first();

        if ($existing) {
            return response()->json(['data' => $this->watchPayload($existing), 'already_exists' => true]);
        }

        $watch = ServerSystemdWatch::query()->create([
            'server_id' => $server->id,
            'unit' => $unit,
            'enabled' => true,
            'is_down' => false,
        ]);

        return response()->json(['data' => $this->watchPayload($watch)], 201);
    }

    public function systemdWatchesToggle(Request $request, Server $server, ServerSystemdWatch $watch): JsonResponse
    {
        $this->authorizeServerManage($request, $server);
        $this->requireAnyFeature($request, ['metrics', 'docker_monitoring', 'alerts']);
        abort_if((int) $watch->server_id !== (int) $server->id, 404);

        $watch->update(['enabled' => ! $watch->enabled]);

        return response()->json(['data' => $this->watchPayload($watch->fresh())]);
    }

    public function systemdWatchesDestroy(Request $request, Server $server, ServerSystemdWatch $watch): JsonResponse
    {
        $this->authorizeServerManage($request, $server);
        $this->requireAnyFeature($request, ['metrics', 'docker_monitoring', 'alerts']);
        abort_if((int) $watch->server_id !== (int) $server->id, 404);

        $watch->delete();

        return response()->json(['ok' => true]);
    }

    public function logAlertsIndex(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);
        $this->requireFeature($request, 'docker_monitoring');

        $rules = LogAlertRule::query()
            ->where('server_id', $server->id)
            ->orderBy('id')
            ->get()
            ->map(fn (LogAlertRule $rule) => $this->logAlertPayload($rule));

        return response()->json(['data' => $rules]);
    }

    public function logAlertsStore(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerManage($request, $server);
        $this->requireFeature($request, 'docker_monitoring');

        $data = $request->validate([
            'source' => ['required', 'in:docker,systemd,pm2'],
            'target' => ['required', 'string', 'max:200'],
            'pattern' => ['required', 'string', 'max:200'],
            'window_minutes' => ['required', 'integer', 'min:1', 'max:60'],
            'threshold_count' => ['required', 'integer', 'min:1', 'max:5000'],
            'cooldown_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'notify_email' => ['sometimes', 'boolean'],
            'notify_slack' => ['sometimes', 'boolean'],
            'notify_discord' => ['sometimes', 'boolean'],
        ]);

        $rule = LogAlertRule::query()->create([
            'server_id' => $server->id,
            'user_id' => $request->user()->id,
            'source' => $data['source'],
            'target' => $data['target'],
            'pattern' => $data['pattern'],
            'window_minutes' => $data['window_minutes'],
            'threshold_count' => $data['threshold_count'],
            'cooldown_minutes' => $data['cooldown_minutes'],
            'notify_email' => array_key_exists('notify_email', $data) ? (bool) $data['notify_email'] : true,
            'notify_slack' => array_key_exists('notify_slack', $data) ? (bool) $data['notify_slack'] : false,
            'notify_discord' => array_key_exists('notify_discord', $data) ? (bool) $data['notify_discord'] : false,
            'enabled' => true,
        ]);

        return response()->json(['data' => $this->logAlertPayload($rule)], 201);
    }

    public function logAlertsToggle(Request $request, Server $server, LogAlertRule $rule): JsonResponse
    {
        $this->authorizeServerManage($request, $server);
        $this->requireFeature($request, 'docker_monitoring');
        abort_if((int) $rule->server_id !== (int) $server->id, 404);

        $rule->update(['enabled' => ! $rule->enabled]);

        return response()->json(['data' => $this->logAlertPayload($rule->fresh())]);
    }

    public function logAlertsDestroy(Request $request, Server $server, LogAlertRule $rule): JsonResponse
    {
        $this->authorizeServerManage($request, $server);
        $this->requireFeature($request, 'docker_monitoring');
        abort_if((int) $rule->server_id !== (int) $server->id, 404);

        $rule->delete();

        return response()->json(['ok' => true]);
    }

    public function collectMetrics(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);
        $this->requireFeature($request, 'metrics');

        try {
            $result = $this->servers->execScript($server, ServerMetricsScript::CORE);

            if (! ($result['ok'] ?? false)) {
                return response()->json([
                    'ok' => false,
                    'message' => $result['message'] ?? 'Script failed.',
                ], 422);
            }

            $data = ServerMetricsScript::parseOutput((string) ($result['output'] ?? ''));

            $metric = ServerMetric::query()->create([
                'server_id' => $server->id,
                ...ServerMetricsScript::metricAttributes($data),
                'recorded_at' => now(),
            ]);

            return response()->json([
                'ok' => true,
                'cpu' => round($metric->cpu_percent ?? 0, 1),
                'ram_pct' => $metric->ramPercent(),
                'swap_pct' => $metric->swapPercent(),
                'disk_pct' => $metric->diskPercent(),
                'ram_used_mb' => $metric->ram_used_mb,
                'ram_total_mb' => $metric->ram_total_mb,
                'swap_used_mb' => $metric->swap_used_mb,
                'swap_total_mb' => $metric->swap_total_mb,
                'disk_used_gb' => $metric->disk_used_gb,
                'disk_total_gb' => $metric->disk_total_gb,
                'load' => $metric->load_avg,
                'recorded_at' => $metric->recorded_at?->toIso8601String(),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function suggestions(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerManage($request, $server);

        $limits = PlanLimits::for($request->user());
        if ($limits->cannot('metrics') && $limits->cannot('alerts') && $limits->cannot('docker_monitoring')) {
            return response()->json([
                'ok' => false,
                'message' => 'Monitoring setup requires Starter or Pro.',
                'upgrade_required' => true,
            ], 403);
        }

        return response()->json($this->setup->suggestions(
            $server,
            $limits->can('docker_monitoring'),
            $limits->can('alerts'),
        ));
    }

    public function apply(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerManage($request, $server);

        $limits = PlanLimits::for($request->user());
        if ($limits->cannot('metrics') && $limits->cannot('alerts') && $limits->cannot('docker_monitoring')) {
            return response()->json([
                'ok' => false,
                'message' => 'Monitoring setup requires Starter or Pro.',
                'upgrade_required' => true,
            ], 403);
        }

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:40'],
            'ids.*' => ['required', 'string', 'max:120'],
            'payloads' => ['sometimes', 'array'],
            'payloads.*' => ['array'],
            'payloads.*.url' => ['nullable', 'string', 'max:2048'],
            'payloads.*.name' => ['nullable', 'string', 'max:120'],
            'payloads.*.status_page_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $payloads = [];
        foreach ($data['payloads'] ?? [] as $id => $payload) {
            if (! is_string($id) || $id === '' || ! is_array($payload)) {
                continue;
            }
            $payloads[$id] = $payload;
        }

        return response()->json($this->setup->apply(
            $server,
            $data['ids'],
            $limits->can('docker_monitoring'),
            $limits->can('alerts'),
            (int) $request->user()->id,
            $payloads,
        ));
    }

    private function requireFeature(Request $request, string $feature): void
    {
        $limits = PlanLimits::for($request->user());
        if ($limits->cannot($feature)) {
            throw new HttpResponseException(response()->json([
                'error' => $limits->upgradeMessage($feature),
                'upgrade_required' => true,
            ], 403));
        }
    }

    /** @param  list<string>  $features */
    private function requireAnyFeature(Request $request, array $features): void
    {
        $limits = PlanLimits::for($request->user());
        foreach ($features as $feature) {
            if ($limits->can($feature)) {
                return;
            }
        }

        $first = $features[0] ?? 'metrics';
        throw new HttpResponseException(response()->json([
            'error' => $limits->upgradeMessage($first),
            'upgrade_required' => true,
        ], 403));
    }

    /** @return array<string, mixed> */
    private function alertRulePayload(ServerAlertRule $rule): array
    {
        return [
            'id' => $rule->id,
            'kind' => $rule->kind ?: 'threshold',
            'metric' => $rule->metric,
            'operator' => $rule->operator,
            'threshold' => $rule->threshold,
            'threshold_value' => $rule->threshold_value,
            'threshold_unit' => $rule->threshold_unit,
            'cooldown_minutes' => $rule->cooldown_minutes,
            'window_minutes' => $rule->window_minutes,
            'breach_count' => $rule->breach_count,
            'roc_minutes' => $rule->roc_minutes,
            'roc_threshold' => $rule->roc_threshold,
            'notify_recovery' => (bool) $rule->notify_recovery,
            'notify_email' => (bool) $rule->notify_email,
            'notify_slack' => (bool) $rule->notify_slack,
            'notify_discord' => (bool) $rule->notify_discord,
            'enabled' => (bool) $rule->enabled,
            'label' => $rule->label(),
            'last_state' => $rule->last_state,
            'last_value' => $rule->last_value,
            'last_alerted_at' => $rule->last_alerted_at?->toIso8601String(),
            'last_evaluated_at' => $rule->last_evaluated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function watchPayload(ServerSystemdWatch $watch): array
    {
        return [
            'id' => $watch->id,
            'unit' => $watch->unit,
            'enabled' => (bool) $watch->enabled,
            'is_down' => (bool) $watch->is_down,
            'last_state' => $watch->last_state,
            'last_alerted_at' => $watch->last_alerted_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function logAlertPayload(LogAlertRule $rule): array
    {
        return [
            'id' => $rule->id,
            'source' => $rule->source,
            'target' => $rule->target,
            'pattern' => $rule->pattern,
            'window_minutes' => $rule->window_minutes,
            'threshold_count' => $rule->threshold_count,
            'cooldown_minutes' => $rule->cooldown_minutes,
            'notify_email' => (bool) $rule->notify_email,
            'notify_slack' => (bool) $rule->notify_slack,
            'notify_discord' => (bool) $rule->notify_discord,
            'enabled' => (bool) $rule->enabled,
            'last_alerted_at' => $rule->last_alerted_at?->toIso8601String(),
        ];
    }
}
