<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\LogAlertRule;
use App\Models\Server;
use Illuminate\Http\Request;

class LogAlertRuleController extends Controller
{
    public function store(Request $request, Server $server)
    {
        $this->authorizeServerManage($request, $server);

        $data = $request->validate([
            'source' => ['required', 'in:docker,systemd,pm2'],
            'target' => ['required', 'string', 'max:200'],
            'pattern' => ['required', 'string', 'max:200'],
            'window_minutes' => ['required', 'integer', 'min:1', 'max:60'],
            'threshold_count' => ['required', 'integer', 'min:1', 'max:5000'],
            'cooldown_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'notify_email' => ['boolean'],
            'notify_slack' => ['boolean'],
            'notify_discord' => ['boolean'],
        ]);

        $data['notify_email'] = $request->boolean('notify_email', true);
        $data['notify_slack'] = $request->boolean('notify_slack');
        $data['notify_discord'] = $request->boolean('notify_discord');

        LogAlertRule::create($data + [
            'server_id' => $server->id,
            'user_id' => $request->user()->id,
            'enabled' => true,
        ]);

        return back()->with('status', 'Log alert rule saved.');
    }

    public function toggle(Request $request, Server $server, LogAlertRule $rule)
    {
        $this->authorizeServerManage($request, $server);
        abort_if($rule->server_id !== $server->id, 404);

        $rule->update(['enabled' => ! $rule->enabled]);

        return back()->with('status', $rule->enabled ? 'Log alert enabled.' : 'Log alert paused.');
    }

    public function destroy(Request $request, Server $server, LogAlertRule $rule)
    {
        $this->authorizeServerManage($request, $server);
        abort_if($rule->server_id !== $server->id, 404);

        $rule->delete();

        return back()->with('status', 'Log alert rule deleted.');
    }
}
