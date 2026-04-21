<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Jobs\RunMigrationJob;
use App\Models\Migration;
use App\Models\Project;
use App\Models\ProjectEnvVar;
use App\Models\Server;
use App\Services\ServerAppDiscoveryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MigrationWebController extends Controller
{
    public function __construct(
        private readonly ServerAppDiscoveryService $appDiscovery,
    ) {}

    public function create(Request $request, Project $project): View
    {
        abort_if($project->user_id !== $request->user()->id, 404);

        $source = $project->server;
        $servers = Server::query()
            ->where('user_id', $request->user()->id)
            ->orderBy('name')
            ->get();

        return view('migrations/create', [
            'project' => $project,
            'sourceServer' => $source,
            'servers' => $servers,
        ]);
    }

    public function index(Request $request, Project $project): View
    {
        abort_if($project->user_id !== $request->user()->id, 404);

        $items = Migration::query()
            ->where('project_id', $project->id)
            ->latest('id')
            ->with(['sourceServer:id,name,host', 'targetServer:id,name,host'])
            ->paginate(20);

        return view('migrations/index', [
            'title' => 'Migrations',
            'project' => $project,
            'migrations' => $items,
        ]);
    }

    public function discoverPaths(Request $request, Project $project): JsonResponse
    {
        abort_if($project->user_id !== $request->user()->id, 404);

        $source = $project->server;
        abort_if(! $source, 422, 'Project has no source server attached.');

        $result = $this->appDiscovery->discover($source, 90);
        if (! ($result['ok'] ?? false)) {
            return response()->json($result, 502);
        }

        $paths = [];
        foreach (($result['apps'] ?? []) as $a) {
            $p = $a['path'] ?? null;
            if (is_string($p) && $p !== '' && str_starts_with($p, '/')) {
                $paths[] = $p;
            }
        }

        return response()->json([
            'ok' => true,
            'paths' => array_values(array_unique($paths)),
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        abort_if($project->user_id !== $request->user()->id, 404);

        $data = $request->validate([
            'target_server_id' => ['required', 'integer', 'exists:servers,id'],
            'migrate_files'    => ['nullable', 'boolean'],
            'files_paths'      => ['nullable', 'string'],

            'db_engine'   => ['nullable', 'string', 'in:postgres,mysql,mongo'],
            'db_name'     => ['nullable', 'string'],
            'db_host'     => ['nullable', 'string'],
            'db_port'     => ['nullable', 'integer', 'min:1', 'max:65535'],
            'db_user'     => ['nullable', 'string'],
            'db_password' => ['nullable', 'string'],
            'mongo_uri'   => ['nullable', 'string'],
        ]);

        $source = $project->server;
        abort_if(! $source, 422, 'Project has no source server attached.');

        $target = Server::query()
            ->where('id', $data['target_server_id'])
            ->where('user_id', $request->user()->id)
            ->first();
        abort_if(! $target, 404);

        $engine = $data['db_engine'] ?? null;
        if ($engine === 'mongo') {
            $data['db_name'] = null;
            $data['db_host'] = null;
            $data['db_port'] = null;
            $data['db_user'] = null;
            $data['db_password'] = null;
        } elseif ($engine === null || $engine === '') {
            $data['db_name'] = null;
            $data['db_host'] = null;
            $data['db_port'] = null;
            $data['db_user'] = null;
            $data['db_password'] = null;
            $data['mongo_uri'] = null;
        } else {
            $data['mongo_uri'] = null;
        }

        // Safety: default to local DBs only (prevents accidental outbound DB probing).
        // Allow remote DB hosts only when explicitly enabled.
        if (in_array($engine, ['mysql', 'postgres'], true)) {
            $host = trim((string) ($data['db_host'] ?? ''));
            if ($host !== '' && ! $this->isLocalDbHost($host) && ! config('stackpilot.migrations.allow_remote_db', false)) {
                return back()->withErrors([
                    'db_host' => 'Remote DB hosts are disabled on this instance. Use 127.0.0.1/localhost or enable stackpilot.migrations.allow_remote_db.',
                ])->withInput();
            }
        }

        $migration = Migration::query()->create([
            'user_id' => $request->user()->id,
            'team_id' => $request->user()->current_team_id,
            'project_id' => $project->id,
            'source_server_id' => $source->id,
            'target_server_id' => $target->id,
            'status' => Migration::STATUS_QUEUED,
            'migrate_files' => (bool) ($data['migrate_files'] ?? true),
            'files_paths' => $data['files_paths'] ?? ($project->deploy_path ? ($project->deploy_path."\n") : null),
            'db_engine' => $engine,
            'db_name' => $data['db_name'] ?? null,
            'db_host' => $data['db_host'] ?? null,
            'db_port' => $data['db_port'] ?? null,
            'db_user' => $data['db_user'] ?? null,
            'db_password' => $data['db_password'] ?? null,
            'mongo_uri' => $data['mongo_uri'] ?? null,
        ]);

        RunMigrationJob::dispatch($migration->id);

        return redirect()
            ->route('migrations.show', ['project' => $project->id, 'migration' => $migration->id])
            ->with('success', 'Migration queued. This does not delete anything from the source server.');
    }

    private function isLocalDbHost(string $host): bool
    {
        $h = strtolower(trim($host));
        return in_array($h, ['localhost', '127.0.0.1', '::1'], true);
    }

    public function show(Request $request, Project $project, Migration $migration): View
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if($migration->project_id !== $project->id, 404);

        $migration->loadMissing(['sourceServer', 'targetServer']);

        $envVars = ProjectEnvVar::query()
            ->where('project_id', $project->id)
            ->whereNull('environment_id')
            ->orderBy('key')
            ->get(['key', 'value']);

        /** @var array<string, mixed> $baseVars */
        $baseVars = $envVars->mapWithKeys(fn (ProjectEnvVar $v) => [$v->key => $v->value])->all();
        $dotEnv = $this->renderDotEnv($baseVars);

        $dbBlock = null;
        if ($migration->db_engine === 'mysql' && $migration->db_name) {
            $dbBlock = $this->renderDotEnv([
                'DB_CONNECTION' => 'mysql',
                'DB_HOST'       => $migration->db_host ?: '127.0.0.1',
                'DB_PORT'       => (string) ($migration->db_port ?: 3306),
                'DB_DATABASE'   => $migration->db_name,
                'DB_USERNAME'   => $migration->db_user ?: 'root',
                'DB_PASSWORD'   => $migration->db_password ?: '',
            ]);
        } elseif ($migration->db_engine === 'postgres' && $migration->db_name) {
            $dbBlock = $this->renderDotEnv([
                'DB_CONNECTION' => 'pgsql',
                'DB_HOST'       => $migration->db_host ?: '127.0.0.1',
                'DB_PORT'       => (string) ($migration->db_port ?: 5432),
                'DB_DATABASE'   => $migration->db_name,
                'DB_USERNAME'   => $migration->db_user ?: 'postgres',
                'DB_PASSWORD'   => $migration->db_password ?: '',
            ]);
        }

        return view('migrations/show', [
            'project' => $project,
            'migration' => $migration,
            'dotEnv' => $dotEnv,
            'dotEnvDbBlock' => $dbBlock,
        ]);
    }

    /**
     * Render a copy/paste-ready .env snippet.
     *
     * @param  array<string, mixed>  $vars
     */
    private function renderDotEnv(array $vars): string
    {
        $lines = [];
        foreach ($vars as $k => $v) {
            $key = strtoupper(trim((string) $k));
            if ($key === '' || ! preg_match('/^[A-Z0-9_]+$/', $key)) {
                continue;
            }

            if ($v === null) {
                $lines[] = $key.'=';
                continue;
            }

            $value = (string) $v;

            // Keep simple values unquoted for readability.
            if ($value !== '' && preg_match('/^[A-Za-z0-9_\\.\\-\\/]+$/', $value) === 1) {
                $lines[] = $key.'='.$value;
                continue;
            }

            $value = str_replace(["\\", "\"", "\r", "\n"], ["\\\\", "\\\"", '', "\\n"], $value);
            $lines[] = $key.'="'.$value.'"';
        }

        return implode("\n", $lines)."\n";
    }
}

