<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Jobs\ProvisionStorageServiceJob;
use App\Models\AuditLog;
use App\Models\Server;
use App\Models\StorageBucket;
use App\Models\StorageService;
use App\Services\ServerService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class StorageServiceController extends Controller
{
    public function index(Request $request)
    {
        $user     = $request->user();
        $services = StorageService::query()
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                  ->orWhere('team_id', $user->current_team_id);
            })
            ->with('server')
            ->latest()
            ->get();

        return view('storage.index', [
            'title'    => 'Object Storage',
            'services' => $services,
        ]);
    }

    public function create(Request $request)
    {
        $user    = $request->user();
        $servers = Server::query()
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                  ->orWhere('team_id', $user->current_team_id);
            })
            ->orderBy('name')
            ->get();

        return view('storage.create', [
            'title'   => 'New Storage Server',
            'servers' => $servers,
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'name'         => ['required', 'string', 'max:100'],
            'server_id'    => ['required', 'integer'],
            'port'         => ['required', 'integer', 'min:1', 'max:65535'],
            'console_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'data_path'    => ['required', 'string', 'max:500'],
        ]);

        // Verify the server belongs to this user/team
        $server = Server::query()
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                  ->orWhere('team_id', $user->current_team_id);
            })
            ->findOrFail($data['server_id']);

        $service = StorageService::query()->create([
            'user_id'      => $user->id,
            'team_id'      => $user->current_team_id,
            'server_id'    => $server->id,
            'name'         => $data['name'],
            'status'       => StorageService::STATUS_PENDING,
            'port'         => (int) $data['port'],
            'console_port' => (int) $data['console_port'],
            'data_path'    => rtrim($data['data_path'], '/'),
            'access_key'   => Str::upper(Str::random(20)),
            'secret_key'   => Str::random(40),
        ]);

        AuditLog::record('storage_service.created', $service);

        ProvisionStorageServiceJob::dispatch($service->id);

        return redirect()->route('storage.show', $service)
            ->with('status', 'Storage server is being provisioned. This takes about 30–60 seconds.');
    }

    public function show(Request $request, StorageService $storageService)
    {
        $this->authorizeService($request, $storageService);

        $storageService->loadMissing(['server', 'buckets']);

        return view('storage.show', [
            'title'   => $storageService->name . ' — Storage',
            'service' => $storageService,
        ]);
    }

    public function reprovision(Request $request, StorageService $storageService)
    {
        $this->authorizeService($request, $storageService);

        if ($storageService->status === StorageService::STATUS_PROVISIONING) {
            return back()->with('error', 'Provisioning is already in progress.');
        }

        $storageService->forceFill(['status' => StorageService::STATUS_PENDING])->save();

        ProvisionStorageServiceJob::dispatch($storageService->id);

        AuditLog::record('storage_service.reprovision', $storageService);

        return back()->with('status', 'Re-provisioning started.');
    }

    public function destroy(Request $request, StorageService $storageService)
    {
        $this->authorizeService($request, $storageService);

        AuditLog::record('storage_service.deleted', $storageService, [
            'name'   => $storageService->name,
            'server' => $storageService->server?->name,
        ]);

        $storageService->delete();

        return redirect()->route('storage.index')
            ->with('status', 'Storage service deleted. MinIO may still be running on the server — stop it manually if needed.');
    }

    // ── Bucket management ────────────────────────────────────────────────────

    public function bucketsStore(Request $request, StorageService $storageService, ServerService $serverService)
    {
        $this->authorizeService($request, $storageService);

        if (! $storageService->isActive()) {
            return response()->json(['ok' => false, 'error' => 'Storage service is not active.'], 422);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:63', 'regex:/^[a-z0-9][a-z0-9\-]{1,61}[a-z0-9]$/'],
        ]);

        $bucketName = $data['name'];

        if ($storageService->buckets()->where('name', $bucketName)->exists()) {
            return response()->json(['ok' => false, 'error' => 'Bucket already exists.'], 422);
        }

        $script = $this->buildBucketCreateScript($storageService, $bucketName);

        $storageService->loadMissing('server');
        $result = $serverService->execScript($storageService->server, $script, timeoutSeconds: 30);

        if (! $result['ok']) {
            return response()->json([
                'ok'    => false,
                'error' => 'Failed to create bucket: ' . ($result['output'] ?? $result['message'] ?? 'unknown error'),
            ], 500);
        }

        $bucket = $storageService->buckets()->create(['name' => $bucketName]);

        AuditLog::record('storage_bucket.created', $storageService, ['bucket' => $bucketName]);

        return response()->json(['ok' => true, 'bucket' => $bucket]);
    }

    public function bucketsDestroy(Request $request, StorageService $storageService, StorageBucket $bucket, ServerService $serverService)
    {
        $this->authorizeService($request, $storageService);

        if ($bucket->storage_service_id !== $storageService->id) {
            abort(404);
        }

        $script = $this->buildBucketDeleteScript($storageService, $bucket->name);

        $storageService->loadMissing('server');
        $serverService->execScript($storageService->server, $script, timeoutSeconds: 30);

        AuditLog::record('storage_bucket.deleted', $storageService, ['bucket' => $bucket->name]);

        $bucket->delete();

        return response()->json(['ok' => true]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function authorizeService(Request $request, StorageService $service): void
    {
        $user = $request->user();
        $owned = $service->user_id === $user->id
            || ($user->current_team_id && $service->team_id === $user->current_team_id);

        abort_if(! $owned, 404);
    }

    private function buildBucketCreateScript(StorageService $service, string $bucket): string
    {
        $accessKey = str_replace("'", "'\\''", $service->access_key);
        $secretKey = str_replace("'", "'\\''", $service->secret_key);
        $port      = (int) $service->port;

        return <<<BASH
set -euo pipefail
# Install mc if not present
if ! command -v mc &>/dev/null; then
    ARCH=\$(uname -m); case "\$ARCH" in x86_64) A=amd64;; aarch64) A=arm64;; *) A=amd64;; esac
    curl -fsSL "https://dl.min.io/client/mc/release/linux-\${A}/mc" -o /usr/local/bin/mc
    chmod +x /usr/local/bin/mc
fi
mc alias set sp http://localhost:{$port} '{$accessKey}' '{$secretKey}' --api S3v4 2>&1
mc mb --ignore-existing sp/{$bucket} 2>&1
echo "BUCKET_CREATED=1"
BASH;
    }

    private function buildBucketDeleteScript(StorageService $service, string $bucket): string
    {
        $accessKey = str_replace("'", "'\\''", $service->access_key);
        $secretKey = str_replace("'", "'\\''", $service->secret_key);
        $port      = (int) $service->port;

        return <<<BASH
set -euo pipefail
if ! command -v mc &>/dev/null; then
    ARCH=\$(uname -m); case "\$ARCH" in x86_64) A=amd64;; aarch64) A=arm64;; *) A=amd64;; esac
    curl -fsSL "https://dl.min.io/client/mc/release/linux-\${A}/mc" -o /usr/local/bin/mc
    chmod +x /usr/local/bin/mc
fi
mc alias set sp http://localhost:{$port} '{$accessKey}' '{$secretKey}' --api S3v4 2>&1
mc rb --force sp/{$bucket} 2>&1 || true
echo "BUCKET_DELETED=1"
BASH;
    }
}
