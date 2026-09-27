<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Models\ServerSystemdWatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SystemdWatchController extends Controller
{
    public function store(Request $request, Server $server): RedirectResponse
    {
        $this->authorizeServerManage($request, $server);

        $data = $request->validate([
            'unit' => ['required', 'string', 'max:180'],
        ]);

        $unit = ServerSystemdWatch::normalizeUnit($data['unit']);
        if ($unit === '' || strlen($unit) > 200) {
            return back()->withErrors(['unit' => 'Enter a valid systemd unit name (e.g. nginx or mysql.service).']);
        }

        $exists = ServerSystemdWatch::query()
            ->where('server_id', $server->id)
            ->where('unit', $unit)
            ->exists();

        if ($exists) {
            return back()->with('status', "Already watching {$unit}.");
        }

        ServerSystemdWatch::query()->create([
            'server_id' => $server->id,
            'unit' => $unit,
            'enabled' => true,
            'is_down' => false,
        ]);

        return back()->with('status', "Watching {$unit} — you'll be alerted if it is not active.");
    }

    public function toggle(Request $request, Server $server, ServerSystemdWatch $watch): RedirectResponse
    {
        $this->authorizeServerManage($request, $server);
        abort_if((int) $watch->server_id !== (int) $server->id, 404);

        $watch->update(['enabled' => ! $watch->enabled]);

        return back()->with(
            'status',
            $watch->enabled ? "Watch enabled for {$watch->unit}." : "Watch paused for {$watch->unit}."
        );
    }

    public function destroy(Request $request, Server $server, ServerSystemdWatch $watch): RedirectResponse
    {
        $this->authorizeServerManage($request, $server);
        abort_if((int) $watch->server_id !== (int) $server->id, 404);

        $unit = $watch->unit;
        $watch->delete();

        return back()->with('status', "Stopped watching {$unit}.");
    }
}
