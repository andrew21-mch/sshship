<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Services\PlanLimits;
use App\Services\ServerMonitoringSetupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServerMonitoringSetupController extends Controller
{
    public function __construct(
        private readonly ServerMonitoringSetupService $setup,
    ) {}

    public function suggestions(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerManage($request, $server);

        $limits = PlanLimits::for($request->user());
        if ($limits->cannot('metrics') && $limits->cannot('alerts') && $limits->cannot('docker_monitoring')) {
            return response()->json(['ok' => false, 'message' => 'Monitoring setup requires Starter or Pro.'], 403);
        }

        $result = $this->setup->suggestions(
            $server,
            $limits->can('docker_monitoring'),
            $limits->can('alerts'),
        );

        return response()->json($result);
    }

    public function apply(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerManage($request, $server);

        $limits = PlanLimits::for($request->user());
        if ($limits->cannot('metrics') && $limits->cannot('alerts') && $limits->cannot('docker_monitoring')) {
            return response()->json(['ok' => false, 'message' => 'Monitoring setup requires Starter or Pro.'], 403);
        }

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:40'],
            'ids.*' => ['required', 'string', 'max:120'],
            'payloads' => ['sometimes', 'array'],
            'payloads.*' => ['array'],
            'payloads.*.url' => ['nullable', 'string', 'max:2048'],
            'payloads.*.name' => ['nullable', 'string', 'max:120'],
            'payloads.*.status_page_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $payloads = [];
        foreach ($data['payloads'] ?? [] as $id => $payload) {
            if (! is_string($id) || $id === '' || ! is_array($payload)) {
                continue;
            }
            $payloads[$id] = $payload;
        }

        $result = $this->setup->apply(
            $server,
            $data['ids'],
            $limits->can('docker_monitoring'),
            $limits->can('alerts'),
            (int) $request->user()->id,
            $payloads,
        );

        return response()->json($result);
    }
}
