<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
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

        $cacheKey = "terminal:{$token}";
        $creds = Cache::pull($cacheKey); // pull = get + delete (one-time use)

        if (! $creds) {
            return response()->json(['error' => 'invalid or expired token'], 401);
        }

        $out = [
            'host'            => $creds['host'],
            'port'            => $creds['port'],
            'ssh_user'        => $creds['ssh_user'],
            'ssh_private_key' => $creds['ssh_private_key'],
        ];
        if (! empty($creds['ssh_known_hosts']) && is_string($creds['ssh_known_hosts'])) {
            $out['ssh_known_hosts'] = $creds['ssh_known_hosts'];
        }

        return response()->json($out);
    }
}
