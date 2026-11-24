<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Models\User;
use App\Services\TeamAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Called by the Go executor to exchange a one-time token for SSH credentials.
 * Protected by the executor shared secret (checked in routes/api.php middleware).
 */
class InternalTerminalController extends Controller
{
    public function credentials(Request $request)
    {
        $token = $request->input('token');

        if (! $token) {
            return response()->json(['error' => 'token required'], 422);
        }

        $ref = Cache::pull('terminal:'.hash('sha256', (string) $token)); // one-time use

        if (! is_array($ref) || empty($ref['server_id'])) {
            return response()->json(['error' => 'invalid or expired token'], 401);
        }

        $server = Server::query()->find((int) $ref['server_id']);
        $user = User::query()->find((int) ($ref['user_id'] ?? 0));
        // Re-check access at redemption time (member may have been removed in the last 60s).
        if (! $server || ! $user || ! TeamAccess::for($user)->canOperateServer($server)) {
            return response()->json(['error' => 'invalid or expired token'], 401);
        }

        $creds = $server->executorSshPayload();
        $out = [
            'host'            => $creds['host'],
            'port'            => $creds['port'],
            'ssh_user'        => $creds['ssh_user'],
            'ssh_private_key' => $creds['ssh_private_key'],
        ];
        if (! empty($creds['ssh_known_hosts'])) {
            $out['ssh_known_hosts'] = $creds['ssh_known_hosts'];
        }

        return response()->json($out);
    }
}
