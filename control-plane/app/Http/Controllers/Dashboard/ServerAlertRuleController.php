<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Models\ServerAlertRule;
use Illuminate\Http\Request;

class ServerAlertRuleController extends Controller
{
    public function store(Request $request, Server $server)
    {
        $this->authorizeServerManage($request, $server);

        $data = $request->validate([
            'kind'             => ['nullable', 'in:threshold,rate_of_change'],
            'metric'           => ['required', 'in:cpu,ram,disk,cpu_iowait,cpu_steal,net_rx,net_tx,disk_read,disk_write'],
            'operator'         => ['required', 'in:gt,lt'],
            'threshold'        => ['required', 'numeric', 'min:1', 'max:99'],
            'threshold_value'  => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'cooldown_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'window_minutes'   => ['nullable', 'integer', 'min:1', 'max:120'],
            'breach_count'     => ['nullable', 'integer', 'min:1', 'max:120'],
            'roc_minutes'      => ['nullable', 'integer', 'min:2', 'max:240'],
            'roc_threshold'    => ['nullable', 'numeric', 'min:0.1', 'max:99'],
            'notify_recovery'  => ['boolean'],
            'notify_email'     => ['boolean'],
            'notify_slack'     => ['boolean'],
            'notify_discord'   => ['boolean'],
        ]);

        $kind = $data['kind'] ?? 'threshold';
        $window = (int) ($data['window_minutes'] ?? 1);
        $breaches = (int) ($data['breach_count'] ?? 1);
        if ($breaches > $window) {
            $breaches = $window;
        }

        $unit = in_array($data['metric'], ['net_rx', 'net_tx', 'disk_read', 'disk_write'], true) ? 'kbps' : '%';

        // HTML checkboxes: absent = unchecked. Prefer email on unless the form sent 0.
        $data['notify_email'] = $request->boolean('notify_email', true);
        $data['notify_slack'] = $request->boolean('notify_slack');
        $data['notify_discord'] = $request->boolean('notify_discord');
        $data['notify_recovery'] = $request->boolean('notify_recovery', true);

        $server->alertRules()->create($data + [
            'enabled' => true,
            'kind' => $kind,
            'window_minutes' => $window,
            'breach_count' => $breaches,
            'threshold_value' => $data['threshold_value'] ?? $data['threshold'],
            'threshold_unit' => $unit,
        ]);

        return back()->with('status', 'Alert rule saved.');
    }

    public function update(Request $request, Server $server, ServerAlertRule $rule)
    {
        $this->authorizeServerManage($request, $server);
        abort_if($rule->server_id !== $server->id, 404);

        $rule->update(['enabled' => ! $rule->enabled]);

        return back()->with('status', $rule->enabled ? 'Alert enabled.' : 'Alert paused.');
    }

    public function destroy(Request $request, Server $server, ServerAlertRule $rule)
    {
        $this->authorizeServerManage($request, $server);
        abort_if($rule->server_id !== $server->id, 404);

        $rule->delete();

        return back()->with('status', 'Alert rule deleted.');
    }
}
