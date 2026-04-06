<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Services\ServerService;
use Illuminate\Http\Request;

class LogViewerController extends Controller
{
    /** Render the log viewer page */
    public function show(Request $request, Server $server)
    {
        abort_if($server->user_id !== $request->user()->id, 404);

        return view('logs.show', [
            'title'  => 'Log viewer — '.$server->name,
            'server' => $server,
        ]);
    }

    /**
     * SSE stream: tail a file on the remote server.
     * ?file=/var/log/nginx/error.log&lines=100
     */
    public function stream(Request $request, Server $server, ServerService $serverService)
    {
        abort_if($server->user_id !== $request->user()->id, 404);

        $file  = $request->query('file', '/var/log/syslog');
        $lines = min((int) $request->query('lines', 100), 500);

        // Sanitise path — only allow absolute paths, no semicolons/pipes/etc.
        if (! preg_match('#^/[a-zA-Z0-9_./ -]+$#', $file)) {
            return response()->json(['error' => 'Invalid file path.'], 422);
        }

        // Fetch last N lines via exec (one-shot, not a real tail -f — SSE polls every few seconds)
        $script = "tail -n {$lines} ".escapeshellarg($file)." 2>&1";

        return response()->stream(function () use ($server, $script, $serverService) {
            $result  = $serverService->execScript($server, $script);
            $content = $result['output'] ?? ($result['message'] ?? 'Error running command.');

            echo "data: ".json_encode(['lines' => $content])."\n\n";
            ob_flush();
            flush();
        }, 200, [
            'Content-Type'      => 'text/event-stream',
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
