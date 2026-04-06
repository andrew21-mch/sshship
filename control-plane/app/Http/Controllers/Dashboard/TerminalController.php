<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class TerminalController extends Controller
{
    /** Web page — renders the xterm.js terminal for a server */
    public function show(Request $request, Server $server)
    {
        abort_if($server->user_id !== $request->user()->id, 404);

        $executorWsBase = rtrim(config('executor.ws_url', 'ws://127.0.0.1:9090'), '/');

        return view('terminal.show', [
            'title'          => 'Terminal — '.$server->name,
            'server'         => $server,
            'executor_ws_url'=> $executorWsBase,
        ]);
    }

    /** Generate a one-time 60-second terminal token and return it as JSON */
    public function token(Request $request, Server $server)
    {
        abort_if($server->user_id !== $request->user()->id, 404);

        $token = Str::random(48);

        $creds = $server->executorSshPayload();
        Cache::put("terminal:{$token}", $creds, now()->addSeconds(60));

        return response()->json(['token' => $token]);
    }
}
