<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Services\ServerService;
use Illuminate\Http\Request;

class LogViewerController extends Controller
{
    /** @var list<string> */
    private const ALLOWED_LOG_ROOTS = [
        '/var/log',
        '/usr/local/var/log',
    ];

    /** Render the log viewer page */
    public function show(Request $request, Server $server)
    {
        $this->authorizeServerOperate($request, $server);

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
        $this->authorizeServerOperate($request, $server);

        $file  = (string) $request->query('file', '/var/log/syslog');
        $lines = max(1, min((int) $request->query('lines', 100), 500));

        if (! preg_match('#^/[a-zA-Z0-9_./ -]+$#', $file) || str_contains($file, '..')) {
            return response()->json(['error' => 'Invalid file path.'], 422);
        }

        $quotedFile = escapeshellarg($file);
        $allowedRoots = implode(' ', array_map('escapeshellarg', self::ALLOWED_LOG_ROOTS));
        $script = <<<BASH
set -euo pipefail
FILE=$(readlink -f -- {$quotedFile} 2>/dev/null || true)
if [ -z "\$FILE" ] || [ ! -f "\$FILE" ]; then
  echo "Requested log file was not found."
  exit 1
fi

ALLOWED=0
for root in {$allowedRoots}; do
  case "\$FILE" in
    "\$root"/*) ALLOWED=1; break ;;
  esac
done

if [ "\$ALLOWED" -ne 1 ]; then
  echo "Requested path is outside allowed log directories."
  exit 1
fi

tail -n {$lines} -- "\$FILE" 2>&1
BASH;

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
