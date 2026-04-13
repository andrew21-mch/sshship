<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Jobs\RunMigrationJob;
use App\Models\Migration;
use App\Models\Project;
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

    public function show(Request $request, Project $project, Migration $migration): View
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if($migration->project_id !== $project->id, 404);

        $migration->loadMissing(['sourceServer', 'targetServer']);

        return view('migrations/show', [
            'project' => $project,
            'migration' => $migration,
        ]);
    }
}

