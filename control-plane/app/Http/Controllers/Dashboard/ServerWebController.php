<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Support\ServerMetricsScript;
use App\Http\Requests\StoreServerRequest;
use App\Models\AuditLog;
use App\Http\Requests\UpdateServerRequest;
use App\Models\Deployment;
use App\Models\Server;
use App\Models\ServerMetric;
use App\Models\UptimeCheck;
use App\Models\Project;
use App\Models\Migration;
use App\Models\ProjectEnvVar;
use App\Services\PlanLimits;
use App\Services\DiskGrowthService;
use App\Services\DockerContainerActionService;
use App\Services\Executor\ExecutorClient;
use App\Services\ProjectService;
use App\Services\ServerAppDiscoveryService;
use App\Services\ServerGroupService;
use App\Services\ServerNginxDiscoveryService;
use App\Services\ServerQuickCommandService;
use App\Services\ServerResetService;
use App\Services\ServerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Jobs\RunMigrationJob;

class ServerWebController extends Controller
{
    public function __construct(
        private readonly ServerService $servers,
        private readonly ServerQuickCommandService $quickCommands,
        private readonly ServerResetService $resetService,
        private readonly ExecutorClient $executor,
        private readonly ServerAppDiscoveryService $appDiscovery,
        private readonly ServerNginxDiscoveryService $nginxDiscovery,
        private readonly ProjectService $projects,
        private readonly ServerGroupService $serverGroups,
        private readonly DockerContainerActionService $dockerActions,
    ) {}

    public function index(Request $request)
    {
        $groupFilter = $request->query('group');
        $query = $this->teamAccess($request)
            ->serversQuery()
            ->with('group')
            ->orderBy('name');

        if ($groupFilter === 'none') {
            $query->whereNull('server_group_id');
        } elseif (is_string($groupFilter) && ctype_digit($groupFilter)) {
            $query->where('server_group_id', (int) $groupFilter);
        }

        $items = $query->paginate(15)->withQueryString();
        $groups = $this->serverGroups->queryForUser($request->user())->withCount('servers')->get();

        // Legacy servers: fill provider on first list view when missing.
        foreach ($items as $server) {
            if (! $server->provider && $server->provider_source !== 'manual') {
                $this->servers->detectProviderIfMissing($server);
            }
        }

        return view('servers.index', [
            'title' => 'Servers',
            'servers' => $items,
            'serverGroups' => $groups,
            'groupFilter' => is_string($groupFilter) ? $groupFilter : null,
            'canManageGroups' => $this->teamAccess($request)->canManageActiveWorkspace(),
            'canAddServer' => $this->teamAccess($request)->canManageActiveWorkspace(),
            'providerDetector' => app(\App\Services\ServerProviderDetector::class),
        ]);
    }

    public function show(Request $request, Server $server)
    {
        $this->authorizeServerView($request, $server);

        if (! $server->provider && $server->provider_source !== 'manual') {
            $this->servers->detectProviderIfMissing($server);
        }

        $server->load(['projects' => fn ($q) => $q->with('deployments', fn ($q) => $q->latest('id')->limit(1))->orderBy('name')]);

        // Last 60 metric samples (1 hour at 1/min)
        $metrics = ServerMetric::where('server_id', $server->id)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->limit(60)
            ->get()
            ->reverse()
            ->values();

        $latestMetric = $metrics->last();

        $timeline = $this->buildServerTimeline($server, $metrics);

        $server->loadMissing([
            'logAlertRules' => fn ($q) => $q->latest('id'),
            'systemdWatches' => fn ($q) => $q->orderBy('unit'),
        ]);

        $access = $this->teamAccess($request);

        $server->makeHidden(['ssh_private_key', 'ssh_known_hosts']);

        $diskGrowth = [];
        if (PlanLimits::for($request->user())->can('metrics')) {
            $diskGrowth = app(DiskGrowthService::class)->analyze($server);
        }

        return view('servers.show', [
            'title'             => $server->name,
            'server'            => $server,
            'metrics'           => $metrics,
            'latestMetric'      => $latestMetric,
            'diskGrowth'        => $diskGrowth,
            'quickCommandItems' => $this->quickCommands->actionSummaries(),
            'timeline'          => $timeline,
            'canManageServer'   => $access->canManageServer($server),
            'canOperateServer'  => $access->canOperateServer($server),
            'workspaceRole'     => $access->roleForServer($server),
        ]);
    }

    public function import(Request $request, Server $server)
    {
        $this->authorizeServerView($request, $server);

        $targets = $this->teamAccess($request)
            ->serversQuery()
            ->orderBy('name')
            ->get();

        return view('servers.import', [
            'title' => 'Import app',
            'server' => $server,
            'servers' => $targets,
        ]);
    }

    public function discoverApps(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerOperate($request, $server);

        $result = $this->appDiscovery->discover($server, 90);

        return response()->json($result, ($result['ok'] ?? false) ? 200 : 502);
    }

    public function inspectApp(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerOperate($request, $server);

        $validated = $request->validate([
            'path' => ['required', 'string', 'max:2048'],
        ]);

        $result = $this->appDiscovery->inspect($server, (string) $validated['path'], 45);
        if (! ($result['ok'] ?? false)) {
            return response()->json($result, 502);
        }

        $env = null;
        if (is_string($result['env_b64'] ?? null) && $result['env_b64']) {
            $raw = base64_decode((string) $result['env_b64'], true);
            if (is_string($raw)) {
                $env = $raw;
            }
        }

        $detected = $this->detectDbFromEnv($env ?? '');

        return response()->json([
            'ok' => true,
            'path' => $result['path'] ?? null,
            'markers' => $result['markers'] ?? [],
            'git_remote' => $result['git_remote'] ?? null,
            'db' => $detected,
            'backup_db' => $this->detectBackupDbFromEnv(
                $env ?? '',
                is_array($result['markers'] ?? null) ? $result['markers'] : [],
                is_string($result['path'] ?? null) ? (string) $result['path'] : null,
                is_string($result['compose_file'] ?? null) ? (string) $result['compose_file'] : null,
            ),
            // We intentionally do not return env content to the browser.
        ]);
    }

    public function nginxSitesJson(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);

        $result = $this->nginxDiscovery->discoverSites($server, 40);

        return response()->json($result, ($result['ok'] ?? false) ? 200 : 502);
    }

    public function importStore(Request $request, Server $server): RedirectResponse
    {
        $this->authorizeServerOperate($request, $server);

        $limits = PlanLimits::for($request->user());
        if (! $limits->canAddProject()) {
            return redirect()->route('servers.show', $server)
                ->with('plan_error', "You've reached the {$limits->maxProjects()}-project limit on the {$limits->planLabel()} plan. Upgrade to add more projects.");
        }

        $data = $request->validate([
            'path' => ['required', 'string', 'max:2048'],
            'name' => ['nullable', 'string', 'max:255'],
            'import_env' => ['sometimes', 'boolean'],
            'queue_migration' => ['sometimes', 'boolean'],
            'target_server_id' => ['nullable', 'integer', 'exists:servers,id'],
        ]);

        $path = trim((string) $data['path']);
        abort_if($path === '' || ! str_starts_with($path, '/'), 422, 'Path must be absolute.');

        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            $name = basename($path);
        }

        // Inspect app (server-side) to pull env + remote metadata.
        $inspect = $this->appDiscovery->inspect($server, $path, 45);
        $envText = '';
        if (($inspect['ok'] ?? false) && is_string($inspect['env_b64'] ?? null) && $inspect['env_b64']) {
            $raw = base64_decode((string) $inspect['env_b64'], true);
            if (is_string($raw)) {
                $envText = $raw;
            }
        }
        $gitRemote = ($inspect['ok'] ?? false) ? ($inspect['git_remote'] ?? null) : null;

        [$project] = $this->projects->create($request->user(), $server, [
            'name' => $name,
            'deployment_type' => $gitRemote ? Project::TYPE_GIT : Project::TYPE_UPLOAD,
            'repo_url' => is_string($gitRemote) && trim($gitRemote) !== '' ? trim($gitRemote) : null,
            'branch' => null,
            'deploy_path' => $path,
            'build_commands' => [],
            'git_deploy_key' => null,
            'git_http_token' => null,
            'nginx_enabled' => false,
            'nginx_domain' => null,
            'nginx_config' => null,
            'ssl_enabled' => false,
            'ssl_email' => null,
            'notify_on_success' => false,
            'notify_on_failure' => true,
            'notify_email' => null,
            'notify_slack_url' => null,
            'notify_discord_url' => null,
            'restart_command' => null,
            'zero_downtime' => false,
            'keep_releases' => 5,
        ]);

        // Optionally import env vars into the project.
        if ($request->boolean('import_env') && $envText !== '') {
            $pairs = $this->parseDotEnv($envText);
            foreach ($pairs as $k => $v) {
                ProjectEnvVar::query()->updateOrCreate(
                    ['project_id' => $project->id, 'environment_id' => null, 'key' => $k],
                    ['value' => $v],
                );
            }
        }

        // Optionally queue a migration right away (copy files + local DB).
        if ($request->boolean('queue_migration')) {
            $targetId = (int) ($data['target_server_id'] ?? 0);
            $target = $targetId > 0
                ? Server::query()->where('id', $targetId)->where('user_id', $request->user()->id)->first()
                : null;
            if ($target) {
                $db = $this->detectDbFromEnv($envText);

                $migration = Migration::query()->create([
                    'user_id' => $request->user()->id,
                    'team_id' => $request->user()->current_team_id,
                    'project_id' => $project->id,
                    'source_server_id' => $server->id,
                    'target_server_id' => $target->id,
                    'status' => Migration::STATUS_QUEUED,
                    'migrate_files' => true,
                    'files_paths' => $path."\n",
                    'db_engine' => $db['engine'] ?? null,
                    'db_name' => $db['name'] ?? null,
                    'db_host' => $db['host'] ?? null,
                    'db_port' => $db['port'] ?? null,
                    'db_user' => $db['user'] ?? null,
                    'db_password' => $db['password'] ?? null,
                    'mongo_uri' => $db['mongo_uri'] ?? null,
                ]);

                RunMigrationJob::dispatch($migration->id);

                return redirect()
                    ->route('migrations.show', ['project' => $project->id, 'migration' => $migration->id])
                    ->with('success', 'Migration queued. This does not delete anything from the source server.');
            }
        }

        return redirect()
            ->route('projects.edit', $project)
            ->with('status', 'Project imported. Review the project settings, build commands, and deploy configuration.');
    }

    /**
     * @return array<string, string>
     */
    private function parseDotEnv(string $raw): array
    {
        $lines = preg_split("/\r\n|\r|\n/", $raw) ?: [];
        $out = [];
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (! str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            if ($k === '') {
                continue;
            }
            $v = trim($v);
            // Strip wrapping quotes.
            if ((str_starts_with($v, '"') && str_ends_with($v, '"')) || (str_starts_with($v, "'") && str_ends_with($v, "'"))) {
                $v = substr($v, 1, -1);
            }
            $out[$k] = $v;
        }
        return $out;
    }

    /**
     * Detect DB settings from env (Laravel-style). Only returns DB when host is localhost.
     *
     * @return array{engine?: string, name?: string, host?: string, port?: int, user?: string, password?: string, mongo_uri?: string}|array{}
     */
    private function detectDbFromEnv(string $envText): array
    {
        $env = $this->parseDotEnv($envText);

        $mongo = $env['MONGO_URI'] ?? ($env['MONGODB_URI'] ?? ($env['MONGO_URL'] ?? null));
        if (is_string($mongo) && trim($mongo) !== '') {
            return [
                'engine' => 'mongo',
                'mongo_uri' => trim($mongo),
            ];
        }

        $engine = $this->inferDatabaseEngine($env);
        if (! $engine) {
            return [];
        }

        $host = (string) ($this->pickEnvValue($env, match ($engine) {
            'postgres' => ['DB_HOST', 'POSTGRES_HOST', 'POSTGRESQL_HOST'],
            'mysql' => ['DB_HOST', 'MYSQL_HOST', 'MARIADB_HOST'],
            default => ['DB_HOST'],
        }) ?? '');
        $host = $host === '' ? '127.0.0.1' : $host;
        $hostLc = strtolower(trim($host));
        $isLocal = in_array($hostLc, ['127.0.0.1', 'localhost', '::1'], true);
        if (! $isLocal) {
            return [];
        }

        $portRaw = $this->pickEnvValue($env, match ($engine) {
            'postgres' => ['DB_PORT', 'POSTGRES_PORT', 'POSTGRESQL_PORT'],
            'mysql' => ['DB_PORT', 'MYSQL_PORT', 'MARIADB_PORT'],
            default => ['DB_PORT'],
        });
        $port = $portRaw !== null && $portRaw !== '' ? (int) $portRaw : ($engine === 'postgres' ? 5432 : 3306);

        return [
            'engine' => $engine,
            'name' => (string) ($this->pickEnvValue($env, match ($engine) {
                'postgres' => ['DB_DATABASE', 'POSTGRES_DB', 'POSTGRES_DATABASE'],
                'mysql' => ['DB_DATABASE', 'MYSQL_DATABASE', 'MARIADB_DATABASE'],
                default => ['DB_DATABASE'],
            }) ?? ''),
            'host' => $host,
            'port' => $port,
            'user' => (string) ($this->pickEnvValue($env, match ($engine) {
                'postgres' => ['DB_USERNAME', 'POSTGRES_USER', 'POSTGRESQL_USER'],
                'mysql' => ['DB_USERNAME', 'MYSQL_USER', 'MARIADB_USER', 'MYSQL_ROOT_USER'],
                default => ['DB_USERNAME'],
            }) ?? ''),
            'password' => (string) ($this->pickEnvValue($env, match ($engine) {
                'postgres' => ['DB_PASSWORD', 'POSTGRES_PASSWORD', 'POSTGRESQL_PASSWORD'],
                'mysql' => ['DB_PASSWORD', 'MYSQL_PASSWORD', 'MARIADB_PASSWORD', 'MYSQL_ROOT_PASSWORD'],
                default => ['DB_PASSWORD'],
            }) ?? ''),
        ];
    }

    /**
     * Detect backup-friendly DB settings from env, including Docker Compose hints.
     *
     * @param  list<string>  $markers
     * @return array<string, mixed>
     */
    private function detectBackupDbFromEnv(
        string $envText,
        array $markers = [],
        ?string $projectRoot = null,
        ?string $composeFile = null
    ): array {
        $env = $this->parseDotEnv($envText);

        $conn = strtolower((string) ($env['DB_CONNECTION'] ?? ''));
        if (in_array($conn, ['sqlite'], true)) {
            $database = trim((string) ($env['DB_DATABASE'] ?? ''));
            if ($database === '') {
                return [];
            }

            return [
                'engine' => 'sqlite',
                'name' => $database,
                'host' => null,
                'port' => null,
                'user' => null,
                'password' => null,
                'suggested_execution_mode' => 'direct',
                'docker_compose_service' => null,
                'docker_compose_path' => null,
                'project_root' => $projectRoot,
            ];
        }

        $engine = $this->inferDatabaseEngine($env);
        if (! $engine) {
            return [];
        }

        $host = trim((string) ($this->pickEnvValue($env, match ($engine) {
            'postgres' => ['DB_HOST', 'POSTGRES_HOST', 'POSTGRESQL_HOST'],
            'mysql' => ['DB_HOST', 'MYSQL_HOST', 'MARIADB_HOST'],
            default => ['DB_HOST'],
        }) ?? ''));
        $host = $host === '' ? '127.0.0.1' : $host;
        $hostLc = strtolower($host);
        $looksLocal = in_array($hostLc, ['127.0.0.1', 'localhost', '::1'], true);
        $hasDockerMarker = in_array('docker', $markers, true);
        $useCompose = $hasDockerMarker && ! $looksLocal;
        $portRaw = $this->pickEnvValue($env, match ($engine) {
            'postgres' => ['DB_PORT', 'POSTGRES_PORT', 'POSTGRESQL_PORT'],
            'mysql' => ['DB_PORT', 'MYSQL_PORT', 'MARIADB_PORT'],
            default => ['DB_PORT'],
        });
        $port = $portRaw !== null && $portRaw !== '' ? (int) $portRaw : ($engine === 'postgres' ? 5432 : 3306);
        $userKeys = match ($engine) {
            'postgres' => ['DB_USERNAME', 'POSTGRES_USER', 'POSTGRESQL_USER'],
            'mysql' => ['DB_USERNAME', 'MYSQL_USER', 'MARIADB_USER', 'MYSQL_ROOT_USER'],
            default => ['DB_USERNAME'],
        };
        $passwordKeys = match ($engine) {
            'postgres' => ['DB_PASSWORD', 'POSTGRES_PASSWORD', 'POSTGRESQL_PASSWORD'],
            'mysql' => ['DB_PASSWORD', 'MYSQL_PASSWORD', 'MARIADB_PASSWORD', 'MYSQL_ROOT_PASSWORD'],
            default => ['DB_PASSWORD'],
        };
        $databaseKeys = match ($engine) {
            'postgres' => ['DB_DATABASE', 'POSTGRES_DB', 'POSTGRES_DATABASE'],
            'mysql' => ['DB_DATABASE', 'MYSQL_DATABASE', 'MARIADB_DATABASE'],
            default => ['DB_DATABASE'],
        };

        return [
            'engine' => $engine,
            'name' => (string) ($this->pickEnvValue($env, $databaseKeys) ?? ''),
            'host' => $host,
            'port' => $port,
            'user' => (string) ($this->pickEnvValue($env, $userKeys) ?? ''),
            'password' => (string) ($this->pickEnvValue($env, $passwordKeys) ?? ''),
            'suggested_execution_mode' => $hasDockerMarker && ! $looksLocal
                ? ($useCompose ? 'docker_compose' : 'docker_container')
                : 'direct',
            'docker_compose_service' => $useCompose ? $host : null,
            'docker_compose_path' => ($hasDockerMarker && $projectRoot) ? ($composeFile ?: $projectRoot) : null,
            'project_root' => $projectRoot,
            'env_keys' => [
                'user' => $this->pickEnvKey($env, $userKeys),
                'password' => $this->pickEnvKey($env, $passwordKeys),
                'database' => $this->pickEnvKey($env, $databaseKeys),
            ],
        ];
    }

    /**
     * @param  array<string, string>  $env
     */
    private function inferDatabaseEngine(array $env): ?string
    {
        $conn = strtolower((string) ($env['DB_CONNECTION'] ?? ''));
        if (in_array($conn, ['pgsql', 'postgres', 'postgresql'], true)) {
            return 'postgres';
        }

        if (in_array($conn, ['mysql', 'mariadb'], true)) {
            return 'mysql';
        }

        if ($this->pickEnvValue($env, ['POSTGRES_DB', 'POSTGRES_USER', 'POSTGRES_PASSWORD', 'POSTGRESQL_USER', 'POSTGRESQL_PASSWORD']) !== null) {
            return 'postgres';
        }

        if ($this->pickEnvValue($env, ['MYSQL_DATABASE', 'MYSQL_USER', 'MYSQL_PASSWORD', 'MYSQL_ROOT_PASSWORD', 'MARIADB_DATABASE', 'MARIADB_USER', 'MARIADB_PASSWORD']) !== null) {
            return 'mysql';
        }

        return null;
    }

    /**
     * @param  array<string, string>  $env
     * @param  array<int, string>  $keys
     */
    private function pickEnvValue(array $env, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $env)) {
                continue;
            }

            $value = trim((string) $env[$key]);
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $env
     * @param  array<int, string>  $keys
     */
    private function pickEnvKey(array $env, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $env)) {
                continue;
            }

            if (trim((string) $env[$key]) !== '') {
                return $key;
            }
        }

        return null;
    }

    /**
     * @return \Illuminate\Support\Collection<int, array{ts:\Carbon\CarbonInterface,type:string,title:string,meta:array,href:?string}>
     */
    private function buildServerTimeline(Server $server, Collection $metrics): Collection
    {
        // Deployments on this server
        $deploymentIds = Deployment::query()
            ->where('server_id', $server->id)
            ->latest('id')
            ->limit(50)
            ->pluck('id');

        $audit = AuditLog::query()
            ->where(function ($q) use ($server, $deploymentIds) {
                $q->where(function ($q) use ($server) {
                    $q->where('auditable_type', Server::class)->where('auditable_id', $server->id);
                });

                if ($deploymentIds->isNotEmpty()) {
                    $q->orWhere(function ($q) use ($deploymentIds) {
                        $q->where('auditable_type', Deployment::class)->whereIn('auditable_id', $deploymentIds);
                    });
                }
            })
            ->latest('created_at')
            ->limit(80)
            ->get();

        $items = collect();

        foreach ($audit as $row) {
            $href = null;
            if ($row->auditable_type === Deployment::class && $row->auditable_id) {
                try {
                    $href = route('deployments.show', $row->auditable_id);
                } catch (\Throwable) {}
            }

            $items->push([
                'ts' => $row->created_at,
                'type' => str_starts_with($row->event, 'deploy.') ? 'deploy' : (str_starts_with($row->event, 'server.alert_') ? 'alert' : 'server'),
                'title' => match ($row->event) {
                    'deploy.started' => 'Deployment started',
                    'deploy.success' => 'Deployment succeeded',
                    'deploy.failed' => 'Deployment failed',
                    'server.alert_triggered' => 'Alert triggered',
                    'server.alert_recovered' => 'Alert recovered',
                    'server.ssh_tested' => 'SSH tested',
                    default => $row->event,
                },
                'meta' => $row->meta ?? [],
                'href' => $href,
            ]);
        }

        // Uptime incidents tied to this server
        $checks = UptimeCheck::query()
            ->where('server_id', $server->id)
            ->with(['incidents' => fn ($q) => $q->latest('started_at')->limit(10)])
            ->get();

        foreach ($checks as $check) {
            foreach ($check->incidents as $incident) {
                $items->push([
                    'ts' => $incident->started_at,
                    'type' => 'uptime',
                    'title' => 'Uptime incident started',
                    'meta' => [
                        'check_name' => $check->name,
                        'status' => $incident->status,
                        'error' => $incident->last_error_message,
                        'http_status' => $incident->last_http_status,
                        'latency_ms' => $incident->last_latency_ms,
                        'resolved_at' => $incident->resolved_at,
                    ],
                    'href' => route('uptime.show', $check),
                ]);

                if ($incident->resolved_at) {
                    $items->push([
                        'ts' => $incident->resolved_at,
                        'type' => 'uptime',
                        'title' => 'Uptime incident resolved',
                        'meta' => [
                            'check_name' => $check->name,
                        ],
                        'href' => route('uptime.show', $check),
                    ]);
                }
            }
        }

        // Metric spike markers (last hour)
        foreach ($metrics as $m) {
            $cpu = (float) ($m->cpu_percent ?? 0);
            $ram = $m->ramPercent();
            $disk = $m->diskPercent();

            if ($cpu >= 90 || $ram >= 90 || $disk >= 90) {
                $top = collect([
                    ['k' => 'CPU', 'v' => $cpu],
                    ['k' => 'RAM', 'v' => $ram],
                    ['k' => 'Disk', 'v' => $disk],
                ])->sortByDesc('v')->first();

                $items->push([
                    'ts' => $m->recorded_at,
                    'type' => 'metrics',
                    'title' => "{$top['k']} high (".round($top['v'], 1)."%)",
                    'meta' => [
                        'cpu' => round($cpu, 1),
                        'ram' => round($ram, 1),
                        'disk' => round($disk, 1),
                        'load' => $m->load_avg,
                    ],
                    'href' => null,
                ]);
            }
        }

        return $items
            ->filter(fn ($i) => filled($i['ts']))
            ->sortByDesc('ts')
            ->take(60)
            ->values();
    }

    public function metricsJson(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);

        $metrics = ServerMetric::where('server_id', $server->id)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->limit(60)
            ->get()
            ->reverse()
            ->values()
            ->map(fn ($m) => [
                'ts'            => $m->recorded_at->toIso8601String(),
                'cpu'           => round($m->cpu_percent ?? 0, 1),
                'cpu_iowait'    => round($m->cpu_iowait_percent ?? 0, 1),
                'cpu_steal'     => round($m->cpu_steal_percent ?? 0, 1),
                'ram_pct'       => $m->ramPercent(),
                'swap_pct'      => $m->swapPercent(),
                'disk_pct'      => $m->diskPercent(),
                'ram_used_mb'   => $m->ram_used_mb,
                'ram_total_mb'  => $m->ram_total_mb,
                'swap_used_mb'  => $m->swap_used_mb,
                'swap_total_mb' => $m->swap_total_mb,
                'disk_used_gb'  => $m->disk_used_gb,
                'disk_total_gb' => $m->disk_total_gb,
                'inode_pct'     => $m->inode_used_percent,
                'load'          => $m->load_avg,
                'net_rx_kbps'   => $m->net_rx_kbps,
                'net_tx_kbps'   => $m->net_tx_kbps,
                'disk_read_kbps'  => $m->disk_read_kbps,
                'disk_write_kbps' => $m->disk_write_kbps,
            ]);

        return response()->json($metrics);
    }

    public function collectMetrics(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);

        try {
            $result = $this->servers->execScript($server, ServerMetricsScript::CORE);

            if (! $result['ok']) {
                return response()->json(['ok' => false, 'message' => $result['message'] ?? 'Script failed.'], 422);
            }

            $data = ServerMetricsScript::parseOutput((string) ($result['output'] ?? ''));

            $metric = \App\Models\ServerMetric::create([
                'server_id' => $server->id,
                ...ServerMetricsScript::metricAttributes($data),
                'recorded_at' => now(),
            ]);

            return response()->json([
                'ok'       => true,
                'cpu'      => round($metric->cpu_percent ?? 0, 1),
                'ram_pct'  => $metric->ramPercent(),
                'swap_pct' => $metric->swapPercent(),
                'disk_pct' => $metric->diskPercent(),
                'ram_used_mb'   => $metric->ram_used_mb,
                'ram_total_mb'  => $metric->ram_total_mb,
                'swap_used_mb'  => $metric->swap_used_mb,
                'swap_total_mb' => $metric->swap_total_mb,
                'disk_used_gb'  => $metric->disk_used_gb,
                'disk_total_gb' => $metric->disk_total_gb,
                'load'     => $metric->load_avg,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function dockerContainersJson(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);
        if ($blocked = $this->rejectLiveInspectIfUnreachable($server)) {
            return $blocked;
        }

        $script = <<<'BASH'
set -euo pipefail
if ! command -v docker >/dev/null 2>&1; then
  echo "NO_DOCKER=1"
  exit 0
fi
docker ps -a --no-trunc --format '{{json .}}'
BASH;

        $res = $this->executor->exec($server->executorSshPayload(), $script, 12);
        if (!($res['ok'] ?? false)) {
            return response()->json(['ok' => false, 'message' => $res['message'] ?? 'Executor error'], 422);
        }

        $lines = array_values(array_filter(array_map('trim', explode("\n", (string) ($res['output'] ?? '')))));
        if (in_array('NO_DOCKER=1', $lines, true)) {
            return response()->json(['ok' => true, 'docker' => false, 'items' => []]);
        }

        $items = [];
        foreach ($lines as $line) {
            $row = json_decode($line, true);
            if (!is_array($row)) {
                continue;
            }
            $items[] = [
                'id' => $row['ID'] ?? null,
                'name' => $row['Names'] ?? null,
                'image' => $row['Image'] ?? null,
                'status' => $row['Status'] ?? null,
                'state' => $row['State'] ?? null,
                'created_at' => $row['CreatedAt'] ?? null,
                'ports' => $row['Ports'] ?? null,
            ];
        }

        return response()->json(['ok' => true, 'docker' => true, 'items' => $items]);
    }

    public function dockerAction(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerOperate($request, $server);
        if ($blocked = $this->rejectLiveInspectIfUnreachable($server)) {
            return $blocked;
        }

        $data = $request->validate([
            'action' => ['required', 'string', Rule::in(DockerContainerActionService::ACTIONS)],
            'container' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9][A-Za-z0-9_.-]{0,199}$/'],
            'confirmation' => ['required', 'string', 'max:200'],
        ]);

        $confirm = (string) $data['confirmation'];
        $expected = (string) $data['container'];
        if ($confirm === '' || strlen($confirm) !== strlen($expected) || ! hash_equals($expected, $confirm)) {
            return response()->json([
                'ok' => false,
                'message' => 'Type the container name exactly to confirm this action.',
                'errors' => ['confirmation' => ['Type the container name exactly to confirm this action.']],
            ], 422);
        }

        $result = $this->dockerActions->run($server, $data['action'], $data['container']);

        AuditLog::record('server.docker_action', $server, [
            'action' => $data['action'],
            'container' => $data['container'],
            'ok' => (bool) ($result['ok'] ?? false),
        ], $request->user());

        return response()->json([
            'ok' => (bool) ($result['ok'] ?? false),
            'action' => $data['action'],
            'container' => $data['container'],
            'output' => $result['output'] ?? '',
            'message' => $result['message'] ?? null,
        ], ($result['ok'] ?? false) ? 200 : 422);
    }

    public function dockerLogsJson(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);

        $data = $request->validate([
            'container' => ['required', 'string', 'max:200'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:5000'],
            'since_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'filter' => ['nullable', 'string', 'max:200'],
        ]);

        $container = $data['container'];
        $lines = (int) ($data['lines'] ?? 200);
        $since = (int) ($data['since_minutes'] ?? 0);
        $filter = trim((string) ($data['filter'] ?? ''));

        $sinceArg = $since > 0 ? ' --since '.escapeshellarg("{$since}m") : '';
        $pipe = $filter !== '' ? ' | grep -F -i '.escapeshellarg($filter).' || true' : '';

        $script = "set -euo pipefail\n".
            "if ! command -v docker >/dev/null 2>&1; then echo 'NO_DOCKER=1'; exit 0; fi\n".
            "docker logs{$sinceArg} --tail ".((int) $lines)." ".escapeshellarg($container)." 2>&1{$pipe}\n";

        $res = $this->executor->exec($server->executorSshPayload(), $script, 30);
        if (!($res['ok'] ?? false)) {
            return response()->json(['ok' => false, 'message' => $res['message'] ?? 'Executor error'], 422);
        }

        $out = (string) ($res['output'] ?? '');
        if (str_contains($out, 'NO_DOCKER=1')) {
            return response()->json(['ok' => true, 'docker' => false, 'logs' => 'Docker not installed on server.']);
        }

        return response()->json(['ok' => true, 'docker' => true, 'logs' => $out]);
    }

    public function dockerLogsDownload(Request $request, Server $server): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorizeServerView($request, $server);

        $data = $request->validate([
            'container' => ['required', 'string', 'max:200'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:5000'],
            'since_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'filter' => ['nullable', 'string', 'max:200'],
        ]);

        $container = $data['container'];
        $lines = (int) ($data['lines'] ?? 500);
        $since = (int) ($data['since_minutes'] ?? 0);
        $filter = trim((string) ($data['filter'] ?? ''));

        $sinceArg = $since > 0 ? ' --since '.escapeshellarg("{$since}m") : '';
        $pipe = $filter !== '' ? ' | grep -F -i '.escapeshellarg($filter).' || true' : '';

        $script = "set -euo pipefail\n".
            "if ! command -v docker >/dev/null 2>&1; then echo 'Docker not installed.'; exit 0; fi\n".
            "docker logs{$sinceArg} --tail ".((int) $lines)." ".escapeshellarg($container)." 2>&1{$pipe}\n";

        $res = $this->executor->exec($server->executorSshPayload(), $script, 60);
        $content = (string) ($res['output'] ?? '');

        $filename = 'docker-'.$container.'-logs.txt';
        $filename = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $filename) ?: 'docker-logs.txt';

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, $filename, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function dockerStatsJson(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);
        if ($blocked = $this->rejectLiveInspectIfUnreachable($server)) {
            return $blocked;
        }

        $script = <<<'BASH'
set -euo pipefail
if ! command -v docker >/dev/null 2>&1; then
  echo "NO_DOCKER=1"
  exit 0
fi
docker stats --no-stream --format '{{json .}}' || true
BASH;

        $res = $this->executor->exec($server->executorSshPayload(), $script, 12);
        if (!($res['ok'] ?? false)) {
            return response()->json(['ok' => false, 'message' => $res['message'] ?? 'Executor error'], 422);
        }

        $lines = array_values(array_filter(array_map('trim', explode("\n", (string) ($res['output'] ?? '')))));
        if (in_array('NO_DOCKER=1', $lines, true)) {
            return response()->json(['ok' => true, 'docker' => false, 'items' => []]);
        }

        $items = [];
        foreach ($lines as $line) {
            $row = json_decode($line, true);
            if (!is_array($row)) continue;
            $items[] = [
                'name' => $row['Name'] ?? null,
                'cpu' => $row['CPUPerc'] ?? null,
                'mem' => $row['MemPerc'] ?? null,
                'mem_usage' => $row['MemUsage'] ?? null,
                'net_io' => $row['NetIO'] ?? null,
                'block_io' => $row['BlockIO'] ?? null,
                'pids' => $row['PIDs'] ?? null,
            ];
        }

        return response()->json(['ok' => true, 'docker' => true, 'items' => $items]);
    }

    public function pm2ProcessesJson(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);
        if ($blocked = $this->rejectLiveInspectIfUnreachable($server)) {
            return $blocked;
        }

        $script = <<<'BASH'
set -euo pipefail
if ! command -v pm2 >/dev/null 2>&1; then
  echo "NO_PM2=1"
  exit 0
fi
pm2 jlist 2>/dev/null || echo '[]'
BASH;

        $res = $this->executor->exec($server->executorSshPayload(), $script, 12);
        if (! ($res['ok'] ?? false)) {
            return response()->json(['ok' => false, 'message' => $res['message'] ?? 'Executor error'], 422);
        }

        $out = trim((string) ($res['output'] ?? ''));
        if ($out === 'NO_PM2=1' || str_contains($out, 'NO_PM2=1')) {
            return response()->json(['ok' => true, 'pm2' => false, 'items' => []]);
        }

        $rows = json_decode($out, true);
        if (! is_array($rows)) {
            return response()->json(['ok' => true, 'pm2' => true, 'items' => []]);
        }

        $items = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $env = is_array($row['pm2_env'] ?? null) ? $row['pm2_env'] : [];
            $monit = is_array($row['monit'] ?? null) ? $row['monit'] : [];
            $memBytes = isset($monit['memory']) && is_numeric($monit['memory']) ? (int) $monit['memory'] : null;
            $cpu = isset($monit['cpu']) && is_numeric($monit['cpu']) ? round((float) $monit['cpu'], 1) : null;

            $items[] = [
                'id' => $row['pm_id'] ?? null,
                'name' => $row['name'] ?? null,
                'status' => $env['status'] ?? null,
                'mode' => $env['exec_mode'] ?? null,
                'cpu' => $cpu,
                'memory' => $this->formatPm2Memory($memBytes),
                'memory_bytes' => $memBytes,
                'restarts' => $env['restart_time'] ?? ($env['unstable_restarts'] ?? null),
                'uptime_ms' => $env['pm_uptime'] ?? null,
            ];
        }

        usort($items, fn ($a, $b) => strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')));

        return response()->json(['ok' => true, 'pm2' => true, 'items' => $items]);
    }

    public function pm2LogsJson(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);

        $data = $request->validate([
            'process' => ['required', 'string', 'max:200', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:5000'],
            'filter' => ['nullable', 'string', 'max:200'],
        ]);

        $process = $data['process'];
        $lines = (int) ($data['lines'] ?? 200);
        $filter = trim((string) ($data['filter'] ?? ''));
        $pipe = $filter !== '' ? ' | grep -F -i '.escapeshellarg($filter).' || true' : '';

        $script = "set -euo pipefail\n".
            "if ! command -v pm2 >/dev/null 2>&1; then echo 'NO_PM2=1'; exit 0; fi\n".
            "pm2 logs ".escapeshellarg($process)." --lines ".((int) $lines)." --nostream --raw 2>&1{$pipe}\n";

        $res = $this->executor->exec($server->executorSshPayload(), $script, 30);
        if (! ($res['ok'] ?? false)) {
            return response()->json(['ok' => false, 'message' => $res['message'] ?? 'Executor error'], 422);
        }

        $out = (string) ($res['output'] ?? '');
        if (str_contains($out, 'NO_PM2=1')) {
            return response()->json(['ok' => true, 'pm2' => false, 'logs' => 'PM2 is not installed on this server.']);
        }

        return response()->json(['ok' => true, 'pm2' => true, 'logs' => $out]);
    }

    public function pm2LogsDownload(Request $request, Server $server): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorizeServerView($request, $server);

        $data = $request->validate([
            'process' => ['required', 'string', 'max:200', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:5000'],
            'filter' => ['nullable', 'string', 'max:200'],
        ]);

        $process = $data['process'];
        $lines = (int) ($data['lines'] ?? 500);
        $filter = trim((string) ($data['filter'] ?? ''));
        $pipe = $filter !== '' ? ' | grep -F -i '.escapeshellarg($filter).' || true' : '';

        $script = "set -euo pipefail\n".
            "if ! command -v pm2 >/dev/null 2>&1; then echo 'PM2 is not installed.'; exit 0; fi\n".
            "pm2 logs ".escapeshellarg($process)." --lines ".((int) $lines)." --nostream --raw 2>&1{$pipe}\n";

        $res = $this->executor->exec($server->executorSshPayload(), $script, 60);
        $content = (string) ($res['output'] ?? '');

        $filename = 'pm2-'.$process.'-logs.txt';
        $filename = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $filename) ?: 'pm2-logs.txt';

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, $filename, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function pm2LogsStream(Request $request, Server $server): StreamedResponse
    {
        $this->authorizeServerOperate($request, $server);

        $data = $request->validate([
            'process' => ['required', 'string', 'max:200', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:5000'],
        ]);

        $process = $data['process'];
        $lines = (int) ($data['lines'] ?? 200);

        $execBase = rtrim($this->executor->baseUrl(), '/');
        $secret = $this->executor->secret();
        $url = $execBase.'/stream/pm2?process='.urlencode($process).'&lines='.$lines;

        $payload = $server->executorSshPayload();

        return response()->stream(function () use ($url, $secret, $payload) {
            @ini_set('output_buffering', 'off');
            @ini_set('zlib.output_compression', '0');

            $res = Http::withHeaders([
                'Authorization' => 'Bearer '.$secret,
                'Accept' => 'text/event-stream',
                'Content-Type' => 'application/json',
            ])->withOptions([
                'stream' => true,
                'read_timeout' => 0,
            ])->post($url, $payload);

            $body = $res->toPsrResponse()->getBody();
            while (! $body->eof()) {
                echo $body->read(8192);
                @ob_flush();
                @flush();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /** @param  int|null  $bytes  */
    private function formatPm2Memory($bytes): ?string
    {
        if ($bytes === null || $bytes < 0) {
            return null;
        }
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1).' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }

    public function systemdServicesJson(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);
        if ($blocked = $this->rejectLiveInspectIfUnreachable($server)) {
            return $blocked;
        }

        $script = <<<'BASH'
set -euo pipefail
if ! command -v systemctl >/dev/null 2>&1; then
  echo "NO_SYSTEMD=1"
  exit 0
fi
systemctl list-units --type=service --all --no-pager --plain --no-legend
BASH;

        $res = $this->executor->exec($server->executorSshPayload(), $script, 12);
        if (!($res['ok'] ?? false)) {
            return response()->json(['ok' => false, 'message' => $res['message'] ?? 'Executor error'], 422);
        }

        $out = (string) ($res['output'] ?? '');
        if (str_contains($out, 'NO_SYSTEMD=1')) {
            return response()->json(['ok' => true, 'systemd' => false, 'items' => []]);
        }

        $items = [];
        foreach (preg_split("/\r?\n/", trim($out)) as $line) {
            $line = trim((string) $line);
            if ($line === '') continue;
            // UNIT LOAD ACTIVE SUB DESCRIPTION
            $parts = preg_split('/\s+/', $line, 5);
            if (!is_array($parts) || count($parts) < 5) continue;
            [$unit, $load, $active, $sub, $desc] = $parts;
            $items[] = [
                'unit' => $unit,
                'load' => $load,
                'active' => $active,
                'sub' => $sub,
                'desc' => $desc,
            ];
        }

        return response()->json(['ok' => true, 'systemd' => true, 'items' => $items]);
    }

    public function systemdJournalJson(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);

        $data = $request->validate([
            'unit' => ['required', 'string', 'max:200'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:2000'],
            'since_minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
            'filter' => ['nullable', 'string', 'max:200'],
        ]);

        $unit = $data['unit'];
        $lines = (int) ($data['lines'] ?? 200);
        $since = (int) ($data['since_minutes'] ?? 0);
        $filter = trim((string) ($data['filter'] ?? ''));

        $sinceArg = $since > 0 ? ' --since '.escapeshellarg("{$since} minutes ago") : '';
        $pipe = $filter !== '' ? ' | grep -F -i '.escapeshellarg($filter).' || true' : '';

        $script = "set -euo pipefail\n".
            "if ! command -v journalctl >/dev/null 2>&1; then echo 'NO_JOURNAL=1'; exit 0; fi\n".
            "journalctl -u ".escapeshellarg($unit)." --no-pager -n ".((int) $lines).$sinceArg." 2>&1{$pipe}\n";

        $res = $this->executor->exec($server->executorSshPayload(), $script, 30);
        if (!($res['ok'] ?? false)) {
            return response()->json(['ok' => false, 'message' => $res['message'] ?? 'Executor error'], 422);
        }

        $out = (string) ($res['output'] ?? '');
        if (str_contains($out, 'NO_JOURNAL=1')) {
            return response()->json(['ok' => true, 'journal' => false, 'logs' => 'journalctl not available.']);
        }

        return response()->json(['ok' => true, 'journal' => true, 'logs' => $out]);
    }

    public function systemdJournalDownload(Request $request, Server $server): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorizeServerView($request, $server);

        $data = $request->validate([
            'unit' => ['required', 'string', 'max:200'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:5000'],
            'since_minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
            'filter' => ['nullable', 'string', 'max:200'],
        ]);

        $unit = $data['unit'];
        $lines = (int) ($data['lines'] ?? 500);
        $since = (int) ($data['since_minutes'] ?? 0);
        $filter = trim((string) ($data['filter'] ?? ''));

        $sinceArg = $since > 0 ? ' --since '.escapeshellarg("{$since} minutes ago") : '';
        $pipe = $filter !== '' ? ' | grep -F -i '.escapeshellarg($filter).' || true' : '';

        $script = "set -euo pipefail\n".
            "if ! command -v journalctl >/dev/null 2>&1; then echo 'journalctl not available.'; exit 0; fi\n".
            "journalctl -u ".escapeshellarg($unit)." --no-pager -n ".((int) $lines).$sinceArg." 2>&1{$pipe}\n";

        $res = $this->executor->exec($server->executorSshPayload(), $script, 60);
        $content = (string) ($res['output'] ?? '');

        $filename = 'journal-'.$unit.'.txt';
        $filename = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $filename) ?: 'journal.txt';

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, $filename, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function dockerLogsStream(Request $request, Server $server): StreamedResponse
    {
        $this->authorizeServerOperate($request, $server);

        $data = $request->validate([
            'container' => ['required', 'string', 'max:200'],
            'tail' => ['nullable', 'integer', 'min:10', 'max:5000'],
        ]);

        $container = $data['container'];
        $tail = (int) ($data['tail'] ?? 200);

        $execBase = rtrim($this->executor->baseUrl(), '/');
        $secret = $this->executor->secret();
        $url = $execBase.'/stream/docker?container='.urlencode($container).'&tail='.$tail;

        $payload = $server->executorSshPayload();

        return response()->stream(function () use ($url, $secret, $payload) {
            @ini_set('output_buffering', 'off');
            @ini_set('zlib.output_compression', '0');

            $res = Http::withHeaders([
                'Authorization' => 'Bearer '.$secret,
                'Accept' => 'text/event-stream',
                'Content-Type' => 'application/json',
            ])->withOptions([
                'stream' => true,
                'read_timeout' => 0,
            ])->post($url, $payload);

            $body = $res->toPsrResponse()->getBody();
            while (! $body->eof()) {
                echo $body->read(8192);
                if (function_exists('fastcgi_finish_request')) {
                    // don't terminate; just hint flush when possible
                }
                @ob_flush();
                @flush();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function systemdJournalStream(Request $request, Server $server): StreamedResponse
    {
        $this->authorizeServerOperate($request, $server);

        $data = $request->validate([
            'unit' => ['required', 'string', 'max:200'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:2000'],
        ]);

        $unit = $data['unit'];
        $lines = (int) ($data['lines'] ?? 200);

        $execBase = rtrim($this->executor->baseUrl(), '/');
        $secret = $this->executor->secret();
        $url = $execBase.'/stream/journal?unit='.urlencode($unit).'&lines='.$lines;

        $payload = $server->executorSshPayload();

        return response()->stream(function () use ($url, $secret, $payload) {
            @ini_set('output_buffering', 'off');
            @ini_set('zlib.output_compression', '0');

            $res = Http::withHeaders([
                'Authorization' => 'Bearer '.$secret,
                'Accept' => 'text/event-stream',
                'Content-Type' => 'application/json',
            ])->withOptions([
                'stream' => true,
                'read_timeout' => 0,
            ])->post($url, $payload);

            $body = $res->toPsrResponse()->getBody();
            while (! $body->eof()) {
                echo $body->read(8192);
                @ob_flush();
                @flush();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function create(Request $request)
    {
        $access = $this->teamAccess($request);
        if (! $access->canManageActiveWorkspace()) {
            return redirect()
                ->route('servers.index')
                ->with('plan_error', 'Only workspace owners and admins can add servers. Switch to your personal workspace or ask an admin.');
        }

        $limits = PlanLimits::for($request->user());

        if (! $limits->canAddServer()) {
            return redirect()->route('servers.index')
                ->with('plan_error', "You've reached the {$limits->maxServers()}-server limit on the {$limits->planLabel()} plan. Upgrade to add more servers.");
        }

        return view('servers.create', [
            'title' => 'Add server',
            'serverGroups' => $this->serverGroups->queryForUser($request->user())->get(),
            'providerOptions' => app(\App\Services\ServerProviderDetector::class)->options(),
        ]);
    }

    public function store(StoreServerRequest $request)
    {
        $access = $this->teamAccess($request);
        if (! $access->canManageActiveWorkspace()) {
            return redirect()
                ->route('servers.index')
                ->with('plan_error', 'Only workspace owners and admins can add servers. Switch to your personal workspace or ask an admin.');
        }

        $limits = PlanLimits::for($request->user());

        if (! $limits->canAddServer()) {
            return back()->with('plan_error', "You've reached the {$limits->maxServers()}-server limit on the {$limits->planLabel()} plan.");
        }

        $server = $this->servers->create($request->user(), $request->validated());

        return redirect()
            ->route('servers.show', $server)
            ->with('status', 'Server "'.$server->name.'" saved. Run Test SSH next to confirm the connection.')
            ->with('prompt_test_ssh', true);
    }

    public function edit(Request $request, Server $server)
    {
        $this->authorizeServerManage($request, $server);

        return view('servers.edit', [
            'title' => 'Edit server',
            'server' => $server,
            'serverGroups' => $this->serverGroups->queryForUser($request->user())->get(),
            'providerOptions' => app(\App\Services\ServerProviderDetector::class)->options(),
        ]);
    }

    public function update(UpdateServerRequest $request, Server $server)
    {
        $this->authorizeServerManage($request, $server);

        $this->servers->update($server, $request->validated());

        return redirect()
            ->route('servers.index')
            ->with('status', 'Server updated.');
    }

    public function updateGroup(Request $request, Server $server)
    {
        $this->authorizeServerManage($request, $server);

        $data = $request->validate([
            'server_group_id' => ['nullable'],
            'server_group_name' => ['nullable', 'string', 'max:80'],
        ]);

        $groupId = $this->serverGroups->resolveGroupId(
            $request->user(),
            $data,
            $server->team_id,
        );

        $server->server_group_id = $groupId;
        $server->save();
        $server->load('group');

        $label = $server->group?->name ?? 'Ungrouped';

        return back()->with('status', $server->name.' → '.$label);
    }

    public function testSsh(Request $request, Server $server): \Illuminate\Http\JsonResponse
    {
        $this->authorizeServerManage($request, $server);

        $result = $this->servers->testSsh($server);

        AuditLog::record('server.ssh_tested', $server, [
            'ok'  => (bool) ($result['ok'] ?? false),
            'via' => 'dashboard',
        ], $request->user());

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function quickCommand(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerOperate($request, $server);

        $keys = array_keys(config('server_quick_commands.actions', []));
        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in($keys)],
        ]);

        $result = $this->quickCommands->run($server, $validated['action']);

        AuditLog::record('server.quick_command', $server, [
            'action' => $validated['action'],
            'ok'     => (bool) ($result['ok'] ?? false),
        ], $request->user());

        return response()->json([
            'ok'      => $result['ok'],
            'output'  => $result['output'] ?? '',
            'message' => $result['message'] ?? null,
            'action'  => $validated['action'],
        ], $result['ok'] ? 200 : 422);
    }

    public function suggestPortJson(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);

        $validated = $request->validate([
            'start' => ['sometimes', 'integer', 'min:1', 'max:65535'],
            'step'  => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);

        $start = (int) ($validated['start'] ?? 3000);
        $step = (int) ($validated['step'] ?? 10);

        // List listening TCP ports and suggest the first free port in the sequence.
        // Uses ss when available; falls back to netstat.
        $script = <<<BASH
set -euo pipefail

START={$start}
STEP={$step}

ports=""
if command -v ss >/dev/null 2>&1; then
  ports="$(ss -lntH 2>/dev/null | awk '{print \$4}' | awk -F: '{print \$NF}' | grep -E '^[0-9]+$' | sort -n | uniq | tr '\n' ' ')"
elif command -v netstat >/dev/null 2>&1; then
  ports="$(netstat -lnt 2>/dev/null | awk 'NR>2 {print \$4}' | awk -F: '{print \$NF}' | grep -E '^[0-9]+$' | sort -n | uniq | tr '\n' ' ')"
fi

is_taken() {
  local p="\$1"
  for x in \$ports; do
    if [ "\$x" = "\$p" ]; then return 0; fi
  done
  return 1
}

candidate="\$START"
tries=0
while [ "\$tries" -lt 200 ]; do
  if ! is_taken "\$candidate"; then
    echo "\$candidate"
    exit 0
  fi
  candidate="\$((candidate + STEP))"
  tries="\$((tries + 1))"
done

echo "0"
exit 0
BASH;

        $res = $this->executor->exec($server->executorSshPayload(), $script, 20);
        if (! ($res['ok'] ?? false)) {
            return response()->json(['ok' => false, 'message' => $res['message'] ?? 'Could not check ports.'], 502);
        }

        $port = (int) trim((string) ($res['output'] ?? ''));
        if ($port <= 0 || $port > 65535) {
            return response()->json(['ok' => false, 'message' => 'Could not suggest a free port.'], 422);
        }

        return response()->json(['ok' => true, 'port' => $port]);
    }

    public function reset(Request $request, Server $server)
    {
        $this->authorizeServerManage($request, $server);

        return view('servers.reset', [
            'title'        => 'Reset & maintenance',
            'server'       => $server,
            'resetActions' => $this->resetService->actionSummaries(),
        ]);
    }

    public function resetRun(Request $request, Server $server): RedirectResponse
    {
        $this->authorizeServerManage($request, $server);

        $keys = array_keys(config('server_reset.actions', []));
        $validated = $request->validate([
            'action'       => ['required', 'string', Rule::in($keys)],
            'confirmation' => ['nullable', 'string', 'max:255'],
        ]);

        $action = $validated['action'];
        if ($this->resetService->requiresConfirmation($action)) {
            $confirm = strtolower(trim((string) ($validated['confirmation'] ?? '')));
            $expected = strtolower(trim($server->name));
            if ($confirm === '' || strlen($confirm) !== strlen($expected) || ! hash_equals($expected, $confirm)) {
                return redirect()
                    ->back()
                    ->withInput()
                    ->withErrors(['confirmation' => 'Type the server name exactly as shown to confirm this action.']);
            }
        }

        $result = $this->resetService->run($server, $action);

        AuditLog::record('server.reset_action', $server, [
            'action' => $action,
            'ok'     => (bool) ($result['ok'] ?? false),
        ], $request->user());

        $output = (string) ($result['output'] ?? '');
        if (strlen($output) > 32000) {
            $output = substr($output, 0, 32000)."\n… (truncated)";
        }

        return redirect()
            ->route('servers.reset', $server)
            ->with($result['ok'] ? 'status' : 'error', $result['ok']
                ? 'Command finished. See output below.'
                : ($result['message'] ?? 'Command failed.'))
            ->with('reset_output', $output)
            ->with('reset_action', $action);
    }

    /**
     * Skip live SSH inspect when metrics collection already knows the host is down.
     * Opening the server page used to fire Docker/PM2/systemd SSH in parallel and
     * stall PHP workers (and the global loader) for minutes.
     */
    private function rejectLiveInspectIfUnreachable(Server $server): ?JsonResponse
    {
        if (! $server->isLikelyUnreachable()) {
            return null;
        }

        return response()->json([
            'ok' => false,
            'skipped' => true,
            'message' => 'This server looks unreachable (metrics collection has been failing). Click Refresh after SSH is working, or use Test SSH.',
        ], 422);
    }

    public function destroy(Request $request, Server $server)
    {
        $this->authorizeServerManage($request, $server);

        $server->delete();

        return redirect()
            ->route('servers.index')
            ->with('status', 'Server deleted.');
    }
}

