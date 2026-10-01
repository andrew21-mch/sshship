<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PushDevice;
use App\Services\FirebasePush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PushDeviceController extends Controller
{
    public function __construct(
        private readonly FirebasePush $firebase,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $devices = PushDevice::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('last_seen_at')
            ->get()
            ->map(fn (PushDevice $d) => [
                'id' => $d->id,
                'platform' => $d->platform,
                'token_hint' => Str::limit($d->token, 12, '…'),
                'last_seen_at' => $d->last_seen_at?->toIso8601String(),
                'created_at' => $d->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'firebase_configured' => $this->firebase->serverConfigured() && $this->firebase->webConfigured(),
            'firebase_web' => $this->firebase->webConfig(),
            'devices' => $devices,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->firebase->webConfigured() || ! $this->firebase->serverConfigured()) {
            return response()->json([
                'message' => 'Push notifications are not configured on this deployment.',
            ], 503);
        }

        $data = $request->validate([
            'token' => ['required', 'string', 'min:32', 'max:512'],
            'platform' => ['nullable', 'string', Rule::in(['web', 'android', 'ios'])],
        ]);

        $device = PushDevice::query()->updateOrCreate(
            ['token' => $data['token']],
            [
                'user_id' => $request->user()->id,
                'platform' => $data['platform'] ?? 'web',
                'user_agent' => $request->userAgent() ? Str::limit($request->userAgent(), 512, '') : null,
                'last_seen_at' => now(),
            ]
        );

        return response()->json([
            'device' => [
                'id' => $device->id,
                'platform' => $device->platform,
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
            ],
            'status' => 'Device registered for push.',
        ], 201);
    }

    public function destroy(Request $request, PushDevice $device): JsonResponse
    {
        abort_unless((int) $device->user_id === (int) $request->user()->id, 404);
        $device->delete();

        return response()->json(['status' => 'Device removed.']);
    }

    public function destroyByToken(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
        ]);

        PushDevice::query()
            ->where('user_id', $request->user()->id)
            ->where('token', $data['token'])
            ->delete();

        return response()->json(['status' => 'Device removed.']);
    }
}
