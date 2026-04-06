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
        abort_if($server->user_id !== $request->user()->id, 404);

        $data = $request->validate([
            'metric'           => ['required', 'in:cpu,ram,disk'],
            'operator'         => ['required', 'in:gt,lt'],
            'threshold'        => ['required', 'integer', 'min:1', 'max:99'],
            'cooldown_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'notify_email'     => ['boolean'],
            'notify_slack'     => ['boolean'],
            'notify_discord'   => ['boolean'],
        ]);

        $server->alertRules()->create($data + ['enabled' => true]);

        return back()->with('status', 'Alert rule saved.');
    }

    public function update(Request $request, Server $server, ServerAlertRule $rule)
    {
        abort_if($server->user_id !== $request->user()->id, 404);
        abort_if($rule->server_id !== $server->id, 404);

        $rule->update(['enabled' => ! $rule->enabled]);

        return back()->with('status', $rule->enabled ? 'Alert enabled.' : 'Alert paused.');
    }

    public function destroy(Request $request, Server $server, ServerAlertRule $rule)
    {
        abort_if($server->user_id !== $request->user()->id, 404);
        abort_if($rule->server_id !== $server->id, 404);

        $rule->delete();

        return back()->with('status', 'Alert rule deleted.');
    }
}
