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
use Illuminate\Support\Str;
use Illuminate\View\View;

class DatabaseMigrationWebController extends Controller
{
    public function __construct(
        private readonly ServerDatabaseDiscoveryService $dbDiscovery,
    ) {}

    public function index(Request $request): View
    {
        $items = $this->teamAccess($request)
            ->scopeWorkspace(DatabaseMigration::query())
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
        abort_unless($this->teamAccess($request)->canManageActiveWorkspace(), 403);

        $servers = $this->teamAccess($request)
            ->serversQuery()
            ->orderBy('name')
            ->get();

        return view('database-migrations/create', [
            'title' => 'Database migration',
            'servers' => $servers,
        ]);
    }

    public function listDatabases(Request $request, Server $server): JsonResponse
    {
        $this->authorizeServerView($request, $server);

        $engine = (string) $request->query('engine', '');
        $result = $this->dbDiscovery->listDatabases($server, $engine);

        return response()->json($result, ($result['ok'] ?? false) ? 200 : 422);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->teamAccess($request)->canManageActiveWorkspace(), 403);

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

        // Safety: default to local DBs only (prevents accidental outbound DB probing).
        // Allow remote DB hosts only when explicitly enabled.
        if (in_array($data['db_engine'], ['mysql', 'postgres'], true)) {
            $host = trim((string) ($data['db_host'] ?? ''));
            if ($host !== '' && ! $this->isLocalDbHost($host) && ! config('stackpilot.migrations.allow_remote_db', false)) {
                return back()->withErrors([
                    'db_host' => 'Remote DB hosts are disabled on this instance. Use 127.0.0.1/localhost or enable stackpilot.migrations.allow_remote_db.',
                ])->withInput();
            }
        }

        $access = $this->teamAccess($request);
        $source = $access->serversQuery()->where('id', (int) $data['source_server_id'])->firstOrFail();
        $target = $access->serversQuery()->where('id', (int) $data['target_server_id'])->firstOrFail();
        abort_unless($access->canOperateServer($source) && $access->canOperateServer($target), 403);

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

    private function isLocalDbHost(string $host): bool
    {
        $h = strtolower(trim($host));
        return in_array($h, ['localhost', '127.0.0.1', '::1'], true);
    }

    public function show(Request $request, DatabaseMigration $dbMigration): View
    {
        $this->authorizeWorkspaceResourceManage($request, $dbMigration);

        $dbMigration->loadMissing(['sourceServer', 'targetServer']);

        $dotEnvDbBlock = null;
        if ($dbMigration->status === DatabaseMigration::STATUS_SUCCESS) {
            $vars = [];
            if ($dbMigration->db_engine === 'mongo') {
                if (is_string($dbMigration->mongo_uri) && trim($dbMigration->mongo_uri) !== '') {
                    $vars['MONGO_URI'] = $dbMigration->mongo_uri;
                }
            } else {
                if ($dbMigration->db_name) $vars['DB_DATABASE'] = $dbMigration->db_name;
                if ($dbMigration->db_host) $vars['DB_HOST'] = $dbMigration->db_host;
                if ($dbMigration->db_port) $vars['DB_PORT'] = (string) $dbMigration->db_port;
                if ($dbMigration->db_user) $vars['DB_USERNAME'] = $dbMigration->db_user;
                if (is_string($dbMigration->db_password) && $dbMigration->db_password !== '') {
                    $vars['DB_PASSWORD'] = $dbMigration->db_password;
                }
            }

            if (! empty($vars)) {
                $dotEnvDbBlock = $this->renderDotEnv($vars);
            }
        }

        return view('database-migrations/show', [
            'title' => 'Database migration',
            'migration' => $dbMigration,
            'dotEnvDbBlock' => $dotEnvDbBlock,
        ]);
    }

    /**
     * @param  array<string, string>  $vars
     */
    private function renderDotEnv(array $vars): string
    {
        ksort($vars);

        $out = '';
        foreach ($vars as $k => $v) {
            $k = strtoupper(trim((string) $k));
            if ($k === '') continue;
            $v = (string) $v;

            // Always quote unless it's clearly a simple value.
            $needsQuotes = $v === '' || Str::contains($v, ["\n", "\r", ' ', "\t", '#', '"', "'"]);
            if ($needsQuotes) {
                $v = str_replace(['\\', '"'], ['\\\\', '\\"'], $v);
                $out .= $k.'="'.$v.'"'."\n";
            } else {
                $out .= $k.'='.$v."\n";
            }
        }

        return $out;
    }
}

