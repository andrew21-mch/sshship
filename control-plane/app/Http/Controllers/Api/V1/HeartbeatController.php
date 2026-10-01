<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UptimeCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HeartbeatController extends Controller
{
    public function ping(Request $request, string $token): JsonResponse
    {
        $check = UptimeCheck::query()
            ->where('type', UptimeCheck::TYPE_HEARTBEAT)
            ->where('heartbeat_token', $token)
            ->where('enabled', true)
            ->first();

        if (! $check) {
            return response()->json(['message' => 'Unknown or disabled heartbeat.'], 404);
        }

        $check->forceFill(['last_heartbeat_at' => now()])->save();

        return response()->json([
            'ok' => true,
            'check_id' => $check->id,
            'received_at' => now()->toIso8601String(),
        ]);
    }
}
