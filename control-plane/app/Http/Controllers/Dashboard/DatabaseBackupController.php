<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DatabaseBackup;
use App\Models\Project;
use App\Models\Server;
use App\Models\StorageService;
use App\Services\Executor\ExecutorClient;
use App\Services\ServerRemoteFilesystem;
use App\Services\ServerService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DatabaseBackupController extends Controller
{
    public function __construct(
        private readonly ExecutorClient $executor,
    ) {}

    public function index(Request $request, Project $project)
    {
        $this->authorizeProjectView($request, $project);

        return $this->renderIndex(
            $request,
            $project->loadMissing('server'),
            $project->databaseBackups()->latest()->get(),
            $this->projectRoutes($project),
        );
    }

    public function serverIndex(Request $request, Server $server)
    {
        $this->authorizeServerView($request, $server);

        return $this->renderIndex(
            $request,
            null,
            $server->databaseBackups()->whereNull('project_id')->latest()->get(),
            $this->serverRoutes($server),
            $server,
        );
    }

    public function store(Request $request, Project $project)
    {
        $this->authorizeProjectManage($request, $project);

        $data = $this->validatedBackupData($request);
        try {
            $project->databaseBackups()->create($data + [
                'enabled'   => true,
                'server_id' => $project->server_id,
            ]);
        } catch (QueryException $e) {
            return $this->backupStoreFailed($e);
        }

        return back()->with('status', 'Backup configuration saved.');
    }

    public function serverStore(Request $request, Server $server)
    {
        $this->authorizeServerManage($request, $server);

        $data = $this->validatedBackupData($request);
        try {
            $server->databaseBackups()->create($data + ['enabled' => true]);
        } catch (QueryException $e) {
            return $this->backupStoreFailed($e);
        }

        return back()->with('status', 'Backup configuration saved.');
    }

    public function update(Request $request, Project $project, DatabaseBackup $backup)
    {
        $this->authorizeProjectBackup($request, $project, $backup);

        $backup->update($this->validatedBackupData($request, true));

        return back()->with('status', 'Backup updated.');
    }

    public function serverUpdate(Request $request, Server $server, DatabaseBackup $backup)
    {
        $this->authorizeServerBackup($request, $server, $backup);

        $backup->update($this->validatedBackupData($request, true));

        return back()->with('status', 'Backup updated.');
    }

    public function destroy(Request $request, Project $project, DatabaseBackup $backup)
    {
        $this->authorizeProjectBackup($request, $project, $backup);

        $backup->delete();

        return back()->with('status', 'Backup deleted.');
    }

    public function serverDestroy(Request $request, Server $server, DatabaseBackup $backup)
    {
        $this->authorizeServerBackup($request, $server, $backup);

        $backup->delete();

        return back()->with('status', 'Backup deleted.');
    }

    public function runNow(Request $request, Project $project, DatabaseBackup $backup)
    {
        $this->authorizeProjectBackup($request, $project, $backup);

        return $this->runBackupNow($request, $backup);
    }

    public function serverRunNow(Request $request, Server $server, DatabaseBackup $backup)
    {
        $this->authorizeServerBackup($request, $server, $backup);

        return $this->runBackupNow($request, $backup);
    }

    public function files(Request $request, Project $project, DatabaseBackup $backup, ServerRemoteFilesystem $fs)
    {
        $this->authorizeProjectBackup($request, $project, $backup);

        return $this->backupFilesResponse($backup, $fs);
    }

    public function serverFiles(Request $request, Server $server, DatabaseBackup $backup, ServerRemoteFilesystem $fs)
    {
        $this->authorizeServerBackup($request, $server, $backup);

        return $this->backupFilesResponse($backup, $fs);
    }

    public function downloadFile(Request $request, Project $project, DatabaseBackup $backup, ServerRemoteFilesystem $fs): StreamedResponse|\Illuminate\Http\Response
    {
        $this->authorizeProjectBackup($request, $project, $backup);

        return $this->downloadBackupFile($request, $backup, $fs);
    }

    public function serverDownloadFile(Request $request, Server $server, DatabaseBackup $backup, ServerRemoteFilesystem $fs): StreamedResponse|\Illuminate\Http\Response
    {
        $this->authorizeServerBackup($request, $server, $backup);

        return $this->downloadBackupFile($request, $backup, $fs);
    }

    public function deleteFile(Request $request, Project $project, DatabaseBackup $backup, ServerRemoteFilesystem $fs): JsonResponse
    {
        $this->authorizeProjectBackup($request, $project, $backup);

        return $this->deleteBackupFile($request, $backup, $fs);
    }

    public function serverDeleteFile(Request $request, Server $server, DatabaseBackup $backup, ServerRemoteFilesystem $fs): JsonResponse
    {
        $this->authorizeServerBackup($request, $server, $backup);

        return $this->deleteBackupFile($request, $backup, $fs);
    }

    public function projectDockerContainers(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProjectManage($request, $project);

        $server = $project->server;
        if (! $server) {
            return response()->json(['ok' => false, 'message' => 'No server is attached to this project.'], 422);
        }

        return $this->dockerContainersResponse($server);
    }

    public function serverDockerContainers(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerManage($request, $server);

        return $this->dockerContainersResponse($server);
    }

    public function projectDockerContainerEnv(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProjectManage($request, $project);

        $server = $project->server;
        if (! $server) {
            return response()->json(['ok' => false, 'message' => 'No server is attached to this project.'], 422);
        }

        return $this->dockerContainerEnvResponse($server, $request);
    }

    public function serverDockerContainerEnv(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerManage($request, $server);

        return $this->dockerContainerEnvResponse($server, $request);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, DatabaseBackup>|\Illuminate\Database\Eloquent\Collection<int, DatabaseBackup>  $backups
     * @param  array<string, string>  $routes
     */
    private function renderIndex(Request $request, ?Project $project, $backups, array $routes, ?Server $server = null)
    {
        $user = $request->user();
        $storageServices = StorageService::query()
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere('team_id', $user->current_team_id);
            })
            ->where('status', 'active')
            ->with('buckets')
            ->get();

        $activeServer = $server ?? $project?->server;

        return view('backups.index', [
            'title'           => $server ? 'DB Backups — '.$server->name : 'DB Backups — '.$project->name,
            'scope'           => $server ? 'server' : 'project',
            'project'         => $project,
            'server'          => $activeServer,
            'backups'         => $backups,
            'storageServices' => $storageServices,
            'backupRoutes'    => $routes,
            'inspectAppUrl'   => $activeServer ? route('servers.inspect-app', $activeServer) : null,
            'detectContainersUrl' => $routes['containers'] ?? null,
        ]);
    }

    /** @return array<string, string> */
    private function projectRoutes(Project $project): array
    {
        return [
            'store'     => route('backups.store', $project),
            'run_now'   => route('backups.run-now', [$project, '__ID__']),
            'files'     => route('backups.files', [$project, '__ID__']),
            'download'  => route('backups.files.download', [$project, '__ID__']),
            'delete_file' => route('backups.files.destroy', [$project, '__ID__']),
            'destroy'   => route('backups.destroy', [$project, '__ID__']),
            'containers' => route('backups.containers', $project),
            'container_env' => route('backups.container-env', $project),
        ];
    }

    /** @return array<string, string> */
    private function serverRoutes(Server $server): array
    {
        return [
            'store'     => route('servers.backups.store', $server),
            'run_now'   => route('servers.backups.run-now', [$server, '__ID__']),
            'files'     => route('servers.backups.files', [$server, '__ID__']),
            'download'  => route('servers.backups.files.download', [$server, '__ID__']),
            'delete_file' => route('servers.backups.files.destroy', [$server, '__ID__']),
            'destroy'   => route('servers.backups.destroy', [$server, '__ID__']),
            'containers' => route('servers.backups.containers', $server),
            'container_env' => route('servers.backups.container-env', $server),
        ];
    }

    /** @return array<string, mixed> */
    private function validatedBackupData(Request $request, bool $updating = false): array
    {
        $dbType = (string) $request->input('db_type', 'mysql');
        $executionMode = (string) $request->input('execution_mode', 'direct');
        $isSqlite = $dbType === 'sqlite';
        $requiresNetworkConnection = ! $isSqlite && $executionMode === 'direct';

        $rules = [
            'name'               => ['required', 'string', 'max:100'],
            'db_type'            => ['required', 'in:mysql,mariadb,postgres,sqlite'],
            'db_host'            => [Rule::requiredIf($requiresNetworkConnection), 'nullable', 'string', 'max:255'],
            'db_port'            => [Rule::requiredIf($requiresNetworkConnection), 'nullable', 'string', 'max:10'],
            'db_name'            => ['required', 'string', 'max:255'],
            'db_user'            => ['nullable', 'string', 'max:100'],
            'db_password'        => ['nullable', 'string', 'max:500'],
            'execution_mode'     => ['required', 'in:direct,docker_container,docker_compose'],
            'docker_container'   => [Rule::requiredIf($executionMode === 'docker_container'), 'nullable', 'string', 'max:255'],
            'docker_compose_service' => [Rule::requiredIf($executionMode === 'docker_compose'), 'nullable', 'string', 'max:255'],
            'docker_compose_path' => [Rule::requiredIf($executionMode === 'docker_compose'), 'nullable', 'string', 'max:500'],
            'docker_env_mode' => ['sometimes', 'in:auto,env_keys'],
            'docker_env_user_key' => ['nullable', 'string', 'max:100'],
            'docker_env_password_key' => ['nullable', 'string', 'max:100'],
            'docker_env_db_key' => ['nullable', 'string', 'max:100'],
            'schedule'           => ['required', 'string', 'max:100'],
            'storage_type'       => ['required', 'in:server,s3,storage_service'],
            'storage_path'       => ['required', 'string', 'max:500'],
            'keep_count'         => ['sometimes', 'integer', 'min:0', 'max:100'],
            's3_bucket'          => ['nullable', 'string', 'max:200'],
            's3_region'          => ['nullable', 'string', 'max:50'],
            's3_key'             => ['nullable', 'string', 'max:500'],
            's3_secret'          => ['nullable', 'string', 'max:500'],
            's3_endpoint'        => ['nullable', 'string', 'max:500'],
            'storage_service_id' => [
                'nullable',
                'integer',
                Rule::exists('storage_services', 'id')->where(
                    fn ($q) => $this->teamAccess($request)->scopeWorkspace($q)
                ),
            ],
            'notify_on_success'  => ['sometimes', 'boolean'],
            'notify_on_failure'  => ['sometimes', 'boolean'],
            'notify_email'       => ['nullable', 'email', 'max:255'],
        ];

        if ($updating) {
            $rules['enabled'] = ['boolean'];
        }

        $data = $request->validate($rules);
        $data['notify_on_success'] = $request->boolean('notify_on_success', true);
        $data['notify_on_failure'] = $request->boolean('notify_on_failure', true);
        if (! array_key_exists('keep_count', $data)) {
            $data['keep_count'] = 5;
        } else {
            $data['keep_count'] = max(0, min(100, (int) $data['keep_count']));
        }

        foreach ([
            'db_host',
            'db_port',
            'db_user',
            'db_password',
            'docker_container',
            'docker_compose_service',
            'docker_compose_path',
            'docker_env_mode',
            'docker_env_user_key',
            'docker_env_password_key',
            'docker_env_db_key',
            's3_bucket',
            's3_region',
            's3_key',
            's3_secret',
            's3_endpoint',
            'notify_email',
        ] as $field) {
            if (! array_key_exists($field, $data) || ! is_string($data[$field])) {
                continue;
            }

            $data[$field] = trim($data[$field]);
            if ($data[$field] === '') {
                $data[$field] = null;
            }
        }

        $dockerMode = (string) ($data['execution_mode'] ?? 'direct');
        if (in_array($dockerMode, ['docker_container', 'docker_compose'], true)) {
            // Docker dumps run inside the container — host/port are not used at save time.
            if (! filled($data['db_host'] ?? null)) {
                $data['db_host'] = null;
            }
            if (! filled($data['db_port'] ?? null)) {
                $data['db_port'] = null;
            }
        }

        if (($data['execution_mode'] ?? 'direct') !== 'docker_container') {
            $data['docker_container'] = null;
        }

        if (($data['execution_mode'] ?? 'direct') !== 'docker_compose') {
            $data['docker_compose_service'] = null;
        }

        $dockerMode = (string) ($data['execution_mode'] ?? 'direct');
        if (! in_array($dockerMode, ['docker_container', 'docker_compose'], true)) {
            $data['docker_compose_path'] = null;
            $data['docker_env_mode'] = 'auto';
            $data['docker_env_user_key'] = null;
            $data['docker_env_password_key'] = null;
            $data['docker_env_db_key'] = null;
        } elseif (($data['docker_env_mode'] ?? 'auto') !== 'env_keys') {
            $data['docker_env_mode'] = 'auto';
            $data['docker_env_user_key'] = null;
            $data['docker_env_password_key'] = null;
            $data['docker_env_db_key'] = null;
        }

        return $data;
    }

    private function authorizeProjectBackup(Request $request, Project $project, DatabaseBackup $backup): void
    {
        $this->authorizeProjectManage($request, $project);
        abort_if($backup->project_id !== $project->id, 404);
    }

    private function authorizeServerBackup(Request $request, Server $server, DatabaseBackup $backup): void
    {
        $this->authorizeServerManage($request, $server);
        abort_if($backup->server_id !== $server->id, 404);
        abort_if($backup->project_id !== null, 404);
    }

    private function runBackupNow(Request $request, DatabaseBackup $backup)
    {
        try {
            // Large dumps can take many minutes; avoid PHP killing the request early.
            if (function_exists('set_time_limit')) {
                @set_time_limit(1900);
            }
            @ini_set('max_execution_time', '1900');

            Artisan::call('db-backups:run', ['--backup' => $backup->id]);
            $backup->refresh();
            AuditLog::record('database_backup.run_now', $backup, [
                'ok' => $backup->last_status === 'success',
            ], $request->user());

            return response()->json([
                'ok'     => $backup->last_status === 'success',
                'output' => $backup->last_output,
                'file'   => $backup->last_file,
                'size'   => $backup->lastSizeHuman(),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }

    private function deleteBackupFile(Request $request, DatabaseBackup $backup, ServerRemoteFilesystem $fs): JsonResponse
    {
        $server = $backup->targetServer();
        if (! $server) {
            return response()->json(['ok' => false, 'message' => 'No server is attached to this backup.'], 422);
        }
        if ($backup->storage_type !== 'server') {
            return response()->json(['ok' => false, 'message' => 'Only server-stored backups can be deleted here.'], 422);
        }

        $path = $this->resolveBackupFilePath(
            $backup,
            is_string($request->input('path')) ? (string) $request->input('path') : ''
        );
        if ($path === null) {
            return response()->json(['ok' => false, 'message' => 'Backup file not found.'], 404);
        }

        try {
            $result = $fs->deletePath($server, $path, $this->backupRoots($backup));
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        if (! ($result['ok'] ?? false)) {
            return response()->json([
                'ok' => false,
                'message' => $result['message'] ?? 'Could not delete backup file.',
            ], 422);
        }

        AuditLog::record('database_backup.file_deleted', $backup, [
            'path' => $path,
        ], $request->user());

        return response()->json(['ok' => true, 'path' => $path]);
    }

    private function backupFilesResponse(DatabaseBackup $backup, ServerRemoteFilesystem $fs)
    {
        $server = $backup->targetServer();
        if (! $server) {
            return response()->json(['ok' => false, 'message' => 'No server is attached to this backup.'], 422);
        }
        if ($backup->storage_type !== 'server') {
            return response()->json(['ok' => false, 'message' => 'Only server-stored backups can be listed here.'], 422);
        }

        $dir = $this->backupDirectory($backup);
        try {
            $result = $fs->listDirectory($server, $dir, $this->backupRoots($backup));
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        if (! ($result['ok'] ?? false)) {
            return response()->json($result, 422);
        }

        $entries = array_values(array_filter(
            $result['entries'] ?? [],
            static fn (array $entry): bool => ($entry['type'] ?? '') === 'f'
                && is_string($entry['name'] ?? null)
                && str_ends_with($entry['name'], '.gz')
        ));
        usort($entries, static fn (array $a, array $b): int => strcasecmp($b['name'] ?? '', $a['name'] ?? ''));

        return response()->json([
            'ok'      => true,
            'path'    => $dir,
            'entries' => $entries,
            'items'   => $entries,
        ]);
    }

    private function dockerContainersResponse(Server $server): JsonResponse
    {
        $script = <<<'BASH'
set -euo pipefail
if ! command -v docker >/dev/null 2>&1; then
  echo "NO_DOCKER=1"
  exit 0
fi
IDS="$(docker ps -aq)"
if [ -z "$IDS" ]; then
  echo "[]"
  exit 0
fi
docker inspect $IDS
BASH;

        $res = $this->executor->exec($server->executorSshPayload(), $script, 30);
        if (! ($res['ok'] ?? false)) {
            return response()->json(['ok' => false, 'message' => $res['message'] ?? 'Executor error'], 422);
        }

        $output = trim((string) ($res['output'] ?? ''));
        if ($output === 'NO_DOCKER=1') {
            return response()->json(['ok' => true, 'docker' => false, 'items' => []]);
        }

        $rows = json_decode($output, true);
        if (! is_array($rows)) {
            return response()->json(['ok' => false, 'message' => 'Could not parse Docker container data.'], 422);
        }

        $items = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $labels = is_array($row['Config']['Labels'] ?? null) ? $row['Config']['Labels'] : [];
            $name = ltrim((string) ($row['Name'] ?? ''), '/');
            if ($name === '') {
                continue;
            }

            $items[] = [
                'id' => (string) ($row['Id'] ?? ''),
                'name' => $name,
                'image' => (string) ($row['Config']['Image'] ?? ''),
                'status' => (string) ($row['State']['Status'] ?? ''),
                'running' => (bool) ($row['State']['Running'] ?? false),
                'compose_service' => is_string($labels['com.docker.compose.service'] ?? null) ? $labels['com.docker.compose.service'] : null,
                'compose_project' => is_string($labels['com.docker.compose.project'] ?? null) ? $labels['com.docker.compose.project'] : null,
            ];
        }

        usort($items, static fn (array $a, array $b): int => strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')));

        return response()->json(['ok' => true, 'docker' => true, 'items' => $items]);
    }

    private function dockerContainerEnvResponse(Server $server, Request $request): JsonResponse
    {
        $container = trim((string) $request->query('container', ''));
        $composeService = trim((string) $request->query('compose_service', ''));
        $composePath = trim((string) $request->query('compose_path', ''));

        if ($container === '' && $composeService === '') {
            return response()->json(['ok' => false, 'message' => 'Pick a container or compose service first.'], 422);
        }

        if ($container !== '') {
            $script = 'docker inspect --format '.escapeshellarg('{{json .Config.Env}}').' '.escapeshellarg($container);
        } else {
            $prefix = 'docker compose';
            if ($composePath !== '') {
                if (preg_match('/\.ya?ml$/i', $composePath)) {
                    $prefix .= ' -f '.escapeshellarg($composePath);
                } else {
                    $prefix .= ' --project-directory '.escapeshellarg($composePath);
                }
            }
            $script = $prefix.' exec -T '.escapeshellarg($composeService).' printenv';
        }

        $res = $this->executor->exec($server->executorSshPayload(), $script, 30);
        if (! ($res['ok'] ?? false)) {
            return response()->json(['ok' => false, 'message' => $res['message'] ?? 'Could not read container environment.'], 422);
        }

        $items = $container !== ''
            ? $this->parseDockerInspectEnvOutput(trim((string) ($res['output'] ?? '')))
            : $this->parsePrintenvOutput(trim((string) ($res['output'] ?? '')));

        if ($items === null) {
            return response()->json(['ok' => false, 'message' => 'Could not parse container environment.'], 422);
        }

        usort($items, fn (array $a, array $b): int => strcasecmp((string) $a['key'], (string) $b['key']));

        return response()->json([
            'ok' => true,
            'items' => $items,
            'suggested' => [
                'user' => $this->suggestEnvKey($items, ['DB_USERNAME', 'POSTGRES_USER', 'POSTGRESQL_USER', 'MYSQL_USER', 'MARIADB_USER', 'MYSQL_ROOT_USER', 'PGUSER']),
                'password' => $this->suggestEnvKey($items, ['DB_PASSWORD', 'POSTGRES_PASSWORD', 'POSTGRESQL_PASSWORD', 'MYSQL_PASSWORD', 'MARIADB_PASSWORD', 'MYSQL_ROOT_PASSWORD', 'PGPASSWORD']),
                'database' => $this->suggestEnvKey($items, ['DB_DATABASE', 'POSTGRES_DB', 'POSTGRES_DATABASE', 'MYSQL_DATABASE', 'MARIADB_DATABASE', 'PGDATABASE']),
            ],
        ]);
    }

    /** @return list<array{key: string, value: string, masked: string, sensitive: bool}>|null */
    private function parseDockerInspectEnvOutput(string $output): ?array
    {
        if ($output === '' || $output === 'null') {
            return [];
        }

        $rows = json_decode($output, true);
        if (! is_array($rows)) {
            return null;
        }

        $items = [];
        foreach ($rows as $row) {
            if (! is_string($row) || ! str_contains($row, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $row, 2);
            $key = trim($key);
            if ($key === '') {
                continue;
            }

            $items[] = $this->formatEnvItem($key, $value);
        }

        return $items;
    }

    /** @return list<array{key: string, value: string, masked: string, sensitive: bool}>|null */
    private function parsePrintenvOutput(string $output): ?array
    {
        if ($output === '') {
            return [];
        }

        $items = [];
        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $line = trim((string) $line);
            if ($line === '' || ! str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            if ($key === '') {
                continue;
            }

            $items[] = $this->formatEnvItem($key, $value);
        }

        return $items;
    }

    /** @return array{key: string, value: string, masked: string, sensitive: bool} */
    private function formatEnvItem(string $key, string $value): array
    {
        $sensitive = (bool) preg_match('/(pass|secret|token|key)/i', $key);

        return [
            'key' => $key,
            'value' => $value,
            'masked' => $sensitive ? $this->maskSecretValue($value) : $value,
            'sensitive' => $sensitive,
        ];
    }

    private function maskSecretValue(string $value): string
    {
        $length = strlen($value);
        if ($length <= 4) {
            return str_repeat('•', $length);
        }

        return substr($value, 0, 2).str_repeat('•', min(12, $length - 4)).substr($value, -2);
    }

    /** @param  list<array{key: string, value: string, masked: string, sensitive: bool}>  $items */
    /** @param  list<string>  $candidates */
    private function suggestEnvKey(array $items, array $candidates): ?string
    {
        $keys = array_column($items, 'key');
        foreach ($candidates as $candidate) {
            if (in_array($candidate, $keys, true)) {
                return $candidate;
            }
        }

        return null;
    }

    private function downloadBackupFile(Request $request, DatabaseBackup $backup, ServerRemoteFilesystem $fs): StreamedResponse|\Illuminate\Http\Response
    {
        $server = $backup->targetServer();
        if (! $server) {
            return response('No server is attached to this backup.', 422);
        }
        if ($backup->storage_type !== 'server') {
            return response('Only server-stored backups can be downloaded here.', 422);
        }

        $path = $this->resolveBackupFilePath(
            $backup,
            is_string($request->query('path')) ? (string) $request->query('path') : ''
        );
        if ($path === null) {
            return response('Backup file not found.', 404);
        }

        $maxBytes = (int) config('server_remote_files.max_backup_download_bytes', 536_870_912);
        try {
            $result = $fs->readFile($server, $path, $maxBytes, $this->backupRoots($backup));
        } catch (\Throwable $e) {
            return response($e->getMessage(), 422);
        }

        if (! ($result['ok'] ?? false)) {
            $message = $result['message'] ?? 'Could not read backup file.';
            if ($message === 'File is too large to load in the editor.') {
                $message = 'Backup file exceeds the maximum download size for this instance.';
            }

            return response($message, 422);
        }

        $binary = (bool) ($result['binary'] ?? false);
        $payload = (string) ($result['content'] ?? '');
        $raw = $binary ? (base64_decode($payload, true) ?: '') : $payload;
        if ($binary && $raw === '' && $payload !== '') {
            return response('Could not decode backup file.', 422);
        }

        $filename = basename($path);
        if ($filename === '' || $filename === '/') {
            $filename = 'backup.sql.gz';
        }

        return response()->streamDownload(
            static function () use ($raw): void {
                echo $raw;
            },
            $filename,
            ['Content-Type' => 'application/gzip']
        );
    }

    /** @return list<string> */
    private function backupRoots(DatabaseBackup $backup): array
    {
        return [$this->backupDirectory($backup)];
    }

    private function backupDirectory(DatabaseBackup $backup): string
    {
        return ServerRemoteFilesystem::normalizePathString($backup->storage_path);
    }

    private function resolveBackupFilePath(DatabaseBackup $backup, string $requestedPath): ?string
    {
        $base = $this->backupDirectory($backup);
        $path = ServerRemoteFilesystem::normalizePathString($requestedPath !== '' ? $requestedPath : (string) ($backup->last_file ?? ''));
        if ($path === '/' || ! ServerRemoteFilesystem::pathMatchesAllowedRoot($path, $base) || ! str_ends_with($path, '.gz')) {
            return null;
        }

        return $path;
    }

    private function backupStoreFailed(QueryException $e): \Illuminate\Http\RedirectResponse
    {
        $message = $e->getMessage();
        $hint = 'Could not save backup.';

        if (str_contains($message, '23502') || str_contains($message, 'Not null violation')) {
            $hint .= ' A required database field was empty. For Docker backups, deploy the latest code and run: php artisan migrate --force';
        } elseif (str_contains($message, '42703') || str_contains($message, 'does not exist')) {
            $hint .= ' The database schema is missing a column. Run: php artisan migrate --force';
        }

        return back()->withInput()->with('error', $hint.' ('.$message.')');
    }
}
