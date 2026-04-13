<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Jobs\RunDatabaseMigrationJob;
use App\Models\DatabaseMigration;
use App\Models\Server;
use App\Services\ServerDatabaseDiscoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DatabaseMigrationWebController extends Controller
{
    public function __construct(
        private readonly ServerDatabaseDiscoveryService $dbDiscovery,
    ) {}

    public function index(Request $request): View
    {
        $items = DatabaseMigration::query()
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->with(['sourceServer:id,name,host', 'targetServer:id,name,host'])
            ->paginate(20);

        return view('database-migrations/index', [
            'title' => 'Database migrations',
            'migrations' => $items,
        ]);
    }

    public function create(Request $request): View
    {
        $servers = Server::query()
            ->where('user_id', $request->user()->id)
            ->orderBy('name')
            ->get();

        return view('database-migrations/create', [
            'title' => 'Database migration',
            'servers' => $servers,
        ]);
    }

    public function listDatabases(Request $request, Server $server): JsonResponse
    {
        abort_if($server->user_id !== $request->user()->id, 404);

        $engine = (string) $request->query('engine', '');
        $result = $this->dbDiscovery->listDatabases($server, $engine);

        return response()->json($result, ($result['ok'] ?? false) ? 200 : 422);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'source_server_id' => ['required', 'integer'],
            'target_server_id' => ['required', 'integer', 'different:source_server_id'],
            'db_engine' => ['required', 'in:mysql,postgres,mongo'],
            'db_name' => ['nullable', 'string', 'max:255', 'required_unless:db_engine,mongo'],
            'db_host' => ['nullable', 'string', 'max:255', 'required_unless:db_engine,mongo'],
            'db_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'db_user' => ['nullable', 'string', 'max:255', 'required_unless:db_engine,mongo'],
            'db_password' => ['nullable', 'string', 'max:65535'],
            'mongo_uri' => ['nullable', 'string', 'max:65535', 'required_if:db_engine,mongo'],
        ]);

        $source = Server::query()->where('user_id', $request->user()->id)->findOrFail((int) $data['source_server_id']);
        $target = Server::query()->where('user_id', $request->user()->id)->findOrFail((int) $data['target_server_id']);

        $mig = DatabaseMigration::create([
            'user_id' => $request->user()->id,
            'team_id' => $request->user()->currentTeam?->id,
            'source_server_id' => $source->id,
            'target_server_id' => $target->id,
            'status' => DatabaseMigration::STATUS_QUEUED,
            'db_engine' => $data['db_engine'],
            'db_name' => $data['db_name'] ?? null,
            'db_host' => $data['db_host'] ?? null,
            'db_port' => $data['db_port'] ?? null,
            'db_user' => $data['db_user'] ?? null,
            'db_password' => $data['db_password'] ?? null,
            'mongo_uri' => $data['mongo_uri'] ?? null,
        ]);

        RunDatabaseMigrationJob::dispatch($mig->id);

        return redirect()
            ->route('db-migrations.show', $mig)
            ->with('success', 'Database migration queued.');
    }

    public function show(Request $request, DatabaseMigration $dbMigration): View
    {
        abort_if($dbMigration->user_id !== $request->user()->id, 404);

        $dbMigration->loadMissing(['sourceServer', 'targetServer']);

        return view('database-migrations/show', [
            'title' => 'Database migration',
            'migration' => $dbMigration,
        ]);
    }
}

