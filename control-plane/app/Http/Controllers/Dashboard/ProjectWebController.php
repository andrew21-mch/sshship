<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\Server;
use App\Support\DeployPathResolver;
use App\Services\DeploymentService;
use App\Services\PlanLimits;
use App\Services\ProjectService;
use App\Services\ServerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class ProjectWebController extends Controller
{
    public function __construct(
        private readonly ProjectService $projects,
        private readonly DeploymentService $deployments,
        private readonly ServerService $servers,
    ) {}

    public function index(Request $request)
    {
        $items = $this->teamAccess($request)
            ->projectsQuery()
            ->with('server:id,name,host')
            ->orderBy('name')
            ->paginate(15);

        return view('projects.index', [
            'title' => 'Projects',
            'projects' => $items,
        ]);
    }

    public function create(Request $request)
    {
        abort_unless($this->teamAccess($request)->canCreateInActiveWorkspace(), 403);

        $limits = PlanLimits::for($request->user());

        if (! $limits->canAddProject()) {
            return redirect()->route('projects.index')
                ->with('plan_error', "You've reached the {$limits->maxProjects()}-project limit on the {$limits->planLabel()} plan. Upgrade to add more projects.");
        }

        $servers = $this->teamAccess($request)
            ->serversQuery()
            ->orderBy('name')
            ->get();

        return view('projects.create', [
            'title'  => 'Create project',
            'servers' => $servers,
            'limits' => $limits,
        ]);
    }

    public function store(StoreProjectRequest $request)
    {
        abort_unless($this->teamAccess($request)->canCreateInActiveWorkspace(), 403);

        $user   = $request->user();
        $limits = PlanLimits::for($user);
        $data   = $request->validated();

        if (! $limits->canAddProject()) {
            return back()->with('plan_error', "You've reached the {$limits->maxProjects()}-project limit on the {$limits->planLabel()} plan.");
        }

        // Block docker deployment type unless the plan allows it
        if (($data['deployment_type'] ?? '') === 'docker' && $limits->cannot('docker')) {
            return back()->withInput()->withErrors(['deployment_type' => $limits->upgradeMessage('docker')]);
        }

        $server = $this->teamAccess($request)
            ->serversQuery()
            ->where('id', $data['server_id'])
            ->firstOrFail();
        abort_unless($this->teamAccess($request)->canOperateServer($server), 403);

        [$project, $plainWebhookSecret] = $this->projects->create($user, $server, $data);

        return redirect()
            ->route('projects.show', $project)
            ->with('webhook_secret', $plainWebhookSecret);
    }

    public function show(Request $request, Project $project)
    {
        $this->authorizeProjectView($request, $project);

        $project->load([
            'server:id,name,host,port,ssh_user',
            'servers:id,name,host,port,ssh_user',
            'loadBalanceEntryServer:id,name,host,port,ssh_user',
            'deployments',
        ]);

        $access = $this->teamAccess($request);

        return view('projects.show', [
            'title' => $project->name,
            'project' => $project,
            'canManageProject' => $access->canManageProject($project),
            'canDeployProject' => $access->canDeployProject($project),
            'workspaceRole' => $access->roleForProject($project),
        ]);
    }

    public function edit(Request $request, Project $project)
    {
        $this->authorizeProjectManage($request, $project);

        $servers = $this->teamAccess($request)
            ->serversQuery()
            ->orderBy('name')
            ->get();

        return view('projects.edit', [
            'title'   => 'Edit project',
            'project' => $project,
            'servers' => $servers,
            'limits'  => PlanLimits::for($request->user()),
        ]);
    }

    public function update(UpdateProjectRequest $request, Project $project)
    {
        $this->authorizeProjectManage($request, $project);

        $data = $request->validated();

        // git_deploy_key semantics:
        // - leave blank => keep existing
        // - check "clear" => delete existing (set null)
        if ($request->boolean('clear_git_deploy_key')) {
            $data['git_deploy_key'] = null;
        } elseif (array_key_exists('git_deploy_key', $data) && is_string($data['git_deploy_key']) && trim($data['git_deploy_key']) === '') {
            unset($data['git_deploy_key']);
        }

        // git_http_token semantics:
        // - leave blank => keep existing
        // - check "clear" => delete existing (set null)
        if ($request->boolean('clear_git_http_token')) {
            $data['git_http_token'] = null;
        } elseif (array_key_exists('git_http_token', $data) && is_string($data['git_http_token']) && trim($data['git_http_token']) === '') {
            unset($data['git_http_token']);
        }

        $this->projects->update($project, $data);

        // Sync additional servers (multi-server deploy)
        $additionalIds = array_filter(array_map('intval', $request->input('additional_server_ids', [])));
        // Remove the primary server from additional list if accidentally included
        $additionalIds = array_values(array_diff($additionalIds, [$project->server_id]));

        // Sync pivot: mark additional servers with is_primary=false
        $syncData = array_fill_keys($additionalIds, ['is_primary' => false]);
        $project->servers()->sync($syncData);

        return redirect()
            ->route('projects.show', $project)
            ->with('status', 'Project updated.');
    }

    public function deploy(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProjectDeploy($request, $project);

        $createPath = $request->has('create_deploy_path')
            ? $request->boolean('create_deploy_path')
            : true;

        $deployment = $this->deployments->queueDeploy($request->user(), $project, 'dashboard', $createPath);

        return response()->json([
            'id'     => $deployment->id,
            'status' => $deployment->status,
        ], 201);
    }

    /**
     * Probe whether the resolved deploy directory exists on the primary server (SSH via executor).
     */
    public function deployPathCheck(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProjectDeploy($request, $project);

        $server = $this->primaryServerForProject($project);
        if ($server === null) {
            return response()->json([
                'state'   => 'no_server',
                'path'    => null,
                'message' => 'No server is attached to this project.',
            ], 422);
        }

        $path = DeployPathResolver::workDir(trim((string) $project->deploy_path), $project->name);

        if (! $this->isSafeAutomatedDeployPath($path)) {
            return response()->json([
                'state'   => 'unchecked',
                'path'    => $path,
                'message' => 'This path uses characters we do not probe from the dashboard; deployment can still run.',
            ]);
        }

        $b64 = base64_encode($path);
        $script = str_replace('__B64__', $b64, <<<'BASH'
set -euo pipefail
TARGET="$(echo '__B64__' | base64 -d)"
case "$TARGET" in *..*|"") echo "INVALID"; exit 1 ;; esac
case "$TARGET" in /*) ;; *) echo "INVALID"; exit 1 ;; esac
if [ -d "$TARGET" ]; then echo "EXISTS"; exit 0; fi
if [ -e "$TARGET" ]; then echo "NOTDIR"; exit 0; fi
echo "MISSING"
BASH);

        $result = $this->servers->execScript($server, $script, 30);

        if (! ($result['ok'] ?? false)) {
            return response()->json([
                'state'   => 'error',
                'path'    => $path,
                'message' => $result['message'] ?? 'Remote check failed.',
                'output'  => (string) ($result['output'] ?? ''),
            ], 502);
        }

        $o = trim((string) ($result['output'] ?? ''));
        $lines = preg_split('/\R/u', $o) ?: [];
        $line = trim((string) (end($lines) ?: ''));

        $state = match ($line) {
            'EXISTS' => 'exists',
            'MISSING' => 'missing',
            'NOTDIR' => 'not_directory',
            default => 'error',
        };

        return response()->json([
            'state'  => $state,
            'path'   => $path,
            'output' => $o,
        ]);
    }

    private function primaryServerForProject(Project $project): ?Server
    {
        $project->loadMissing('server');
        $servers = $project->servers()->get();
        if ($servers->isEmpty() && $project->server_id) {
            return $project->server;
        }

        return $servers->first();
    }

    public function healthCheck(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProjectDeploy($request, $project);

        if (empty($project->health_check_url)) {
            return response()->json(['ok' => false, 'error' => 'No health check URL configured.'], 422);
        }

        try {
            $response = Http::timeout(10)->withoutVerifying()->get($project->health_check_url);
            $status   = $response->successful() ? Project::HEALTH_UP : Project::HEALTH_DOWN;
            $code     = $response->status();
        } catch (\Throwable $e) {
            $status = Project::HEALTH_DOWN;
            $code   = 0;
        }

        $project->update([
            'health_check_status'     => $status,
            'health_check_checked_at' => now(),
        ]);

        return response()->json([
            'status'  => $status,
            'code'    => $code,
            'checked' => now()->toDateTimeString(),
        ]);
    }

    public function clone(Request $request, Project $project)
    {
        $this->authorizeProjectManage($request, $project);

        $copy = $project->replicate();
        $copy->name         = $project->name.' (copy)';
        $copy->health_check_status     = Project::HEALTH_UNKNOWN;
        $copy->health_check_checked_at = null;
        $copy->webhook_secret = null; // will be regenerated on first deploy
        $copy->ssl_expires_at = null;
        $copy->ssl_checked_at = null;
        $copy->save();

        // Copy env vars
        foreach ($project->envVars as $var) {
            $copy->envVars()->create(['key' => $var->key, 'value' => $var->value]);
        }

        return redirect()
            ->route('projects.edit', $copy)
            ->with('status', 'Project cloned. Update the name and settings as needed.');
    }

    /**
     * Remove all files and subdirectories inside this project's deploy_path (not the folder itself).
     * Requires Starter+ (SSH terminal plan) — same gate as server reset.
     */
    public function clearDeployDirectory(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeProjectManage($request, $project);

        $request->validate([
            'confirmation' => ['required', 'string', 'max:255'],
        ]);

        $confirm = strtolower(trim((string) $request->input('confirmation')));
        $expected = strtolower(trim($project->name));
        if ($confirm === '' || strlen($confirm) !== strlen($expected) || ! hash_equals($expected, $confirm)) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['confirmation' => 'Type the project name exactly to confirm.']);
        }

        $path = trim((string) $project->deploy_path);
        if (! $this->isSafeAutomatedDeployPath($path)) {
            return redirect()
                ->back()
                ->with('error', 'This deploy path cannot be cleared from the dashboard (use only simple absolute paths: letters, numbers, dots, slashes, hyphens, underscores — no spaces). Use the terminal or fix the path in project settings.');
        }

        $server = $project->server;
        if ($server === null) {
            return redirect()->back()->with('error', 'No server is attached to this project.');
        }

        $b64 = base64_encode($path);
        $script = str_replace('__B64__', $b64, <<<'BASH'
set -euo pipefail
TARGET="$(echo '__B64__' | base64 -d)"
case "$TARGET" in *..*|"") echo "Invalid path"; exit 1 ;; esac
case "$TARGET" in /*) ;; *) echo "Path must be absolute"; exit 1 ;; esac
if [ ! -d "$TARGET" ]; then echo "Not a directory: $TARGET"; exit 1; fi
cd "$TARGET"
find . -mindepth 1 -maxdepth 1 -exec rm -rf {} +
echo "Cleared contents inside: $TARGET"
BASH);

        $result = $this->servers->execScript($server, $script, 120);

        AuditLog::record('project.clear_deploy', $project, [
            'ok'   => (bool) ($result['ok'] ?? false),
            'path' => $path,
        ], $request->user());

        if (! ($result['ok'] ?? false)) {
            return redirect()
                ->back()
                ->with('error', $result['message'] ?? 'Remote command failed.')
                ->with('clear_deploy_output', (string) ($result['output'] ?? ''));
        }

        return redirect()
            ->back()
            ->with('status', 'Deploy directory contents were removed on the server. Run a fresh deploy when ready.')
            ->with('clear_deploy_output', (string) ($result['output'] ?? ''));
    }

    /**
     * Conservative allowlist so we never rm -rf an arbitrary user string.
     */
    private function isSafeAutomatedDeployPath(string $path): bool
    {
        if ($path === '' || strlen($path) > 512) {
            return false;
        }
        if (! str_starts_with($path, '/')) {
            return false;
        }
        if (str_contains($path, '..')) {
            return false;
        }
        if (preg_match('/[^\x20-\x7E]/', $path)) {
            return false;
        }

        return (bool) preg_match('#^/[a-zA-Z0-9_./\-]+$#', $path);
    }

    public function destroy(Request $request, Project $project)
    {
        $this->authorizeProjectManage($request, $project);

        $project->delete();

        return redirect()
            ->route('projects.index')
            ->with('status', 'Project deleted.');
    }
}

