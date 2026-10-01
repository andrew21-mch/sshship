<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreServerRequest;
use App\Models\AuditLog;
use App\Http\Requests\UpdateServerRequest;
use App\Models\Server;
use App\Services\ServerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServerController extends Controller
{
    public function __construct(
        private readonly ServerService $servers,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $items = $this->teamAccess($request)
            ->serversQuery()
            ->orderBy('name')
            ->paginate(50);

        return response()->json($items);
    }

    public function store(StoreServerRequest $request): JsonResponse
    {
        abort_unless($this->teamAccess($request)->canCreateInActiveWorkspace(), 403);

        $server = $this->servers->create($request->user(), $request->validated());

        return response()->json($this->serializeServer($server), 201);
    }

    public function show(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);

        return response()->json($this->serializeServer($server));
    }

    public function update(UpdateServerRequest $request, Server $server): JsonResponse
    {
        $this->authorizeServerManage($request, $server);

        $data = $request->validated();
        $server = $this->servers->update($server, $data);

        return response()->json($this->serializeServer($server));
    }

    public function destroy(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerManage($request, $server);
        $server->delete();

        return response()->json(null, 204);
    }

    public function testSsh(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerOperate($request, $server);

        $result = $this->servers->testSsh($server);

        AuditLog::record('server.ssh_tested', $server, [
            'ok'    => (bool) ($result['ok'] ?? false),
            'via'   => 'api',
        ], $request->user());

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeServer(Server $server): array
    {
        return [
            'id' => $server->id,
            'public_id' => $server->public_id,
            'name' => $server->name,
            'provider' => $server->provider,
            'provider_label' => app(\App\Services\ServerProviderDetector::class)->label($server->provider),
            'provider_source' => $server->provider_source,
            'host' => $server->host,
            'port' => $server->port,
            'ssh_user' => $server->ssh_user,
            'ssh_host_key_pinning' => is_string($server->ssh_known_hosts) && trim($server->ssh_known_hosts) !== '',
            'created_at' => $server->created_at,
            'updated_at' => $server->updated_at,
        ];
    }
}
