<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Jobs\ProvisionGithubRunnerJob;
use App\Jobs\RemoveGithubRunnerJob;
use App\Models\AuditLog;
use App\Models\GithubRunner;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GithubRunnerController extends Controller
{
    public function index(Request $request)
    {
        $runners = $this->teamAccess($request)
            ->scopeWorkspace(GithubRunner::query())
            ->with('server')
            ->latest()
            ->get();

        return view('runners.index', [
            'title' => 'GitHub Runners',
            'runners' => $runners,
        ]);
    }

    public function create(Request $request)
    {
        abort_unless($this->teamAccess($request)->canManageActiveWorkspace(), 403);

        $servers = $this->teamAccess($request)
            ->serversQuery()
            ->orderBy('name')
            ->get();

        $preselectServerId = $request->integer('server_id') ?: null;

        return view('runners.create', [
            'title' => 'New GitHub Runner',
            'servers' => $servers,
            'preselectServerId' => $preselectServerId,
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->teamAccess($request)->canManageActiveWorkspace(), 403);

        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'server_id' => ['required', 'integer'],
            'scope' => ['required', Rule::in([GithubRunner::SCOPE_REPO, GithubRunner::SCOPE_ORG])],
            'github_url' => ['required', 'string', 'max:500'],
            'runner_name' => ['nullable', 'string', 'max:100'],
            'labels' => ['nullable', 'string', 'max:500'],
            'install_path' => ['required', 'string', 'max:500'],
            'github_pat' => ['required', 'string', 'max:500'],
        ]);

        $server = $this->teamAccess($request)
            ->serversQuery()
            ->where('id', $data['server_id'])
            ->firstOrFail();
        abort_unless($this->teamAccess($request)->canManageServer($server), 403);

        $parsed = $this->parseGithubTarget($data['scope'], $data['github_url']);
        if ($parsed === null) {
            return back()
                ->withInput()
                ->withErrors(['github_url' => 'Enter a valid GitHub repo URL (https://github.com/owner/repo) or org URL (https://github.com/org).']);
        }

        $runnerName = trim((string) ($data['runner_name'] ?? ''));
        if ($runnerName === '') {
            $runnerName = 'sshship-'.$server->public_id;
        }

        $labels = $this->normalizeLabels(
            $data['labels'] ?? '',
            defaultExtras: ['sshship', 'server-'.$server->public_id]
        );

        $runner = GithubRunner::query()->create([
            'user_id' => $user->id,
            'team_id' => $user->current_team_id,
            'server_id' => $server->id,
            'name' => $data['name'],
            'status' => GithubRunner::STATUS_PENDING,
            'scope' => $data['scope'],
            'github_url' => $parsed['github_url'],
            'owner' => $parsed['owner'],
            'repo' => $parsed['repo'],
            'org' => $parsed['org'],
            'runner_name' => $runnerName,
            'labels' => $labels,
            'install_path' => rtrim($data['install_path'], '/') ?: '/opt/actions-runner',
            'github_pat' => trim($data['github_pat']),
        ]);

        AuditLog::record('github_runner.created', $runner, [
            'server' => $server->name,
            'scope' => $runner->scope,
            'github_url' => $runner->github_url,
        ]);

        ProvisionGithubRunnerJob::dispatch($runner->id);

        return redirect()->route('runners.show', $runner)
            ->with('status', 'Runner is being installed and registered with GitHub. This usually takes under a minute.');
    }

    public function show(Request $request, GithubRunner $githubRunner)
    {
        $this->authorizeWorkspaceResourceManage($request, $githubRunner);
        $githubRunner->loadMissing('server');

        return view('runners.show', [
            'title' => $githubRunner->name.' — Runner',
            'runner' => $githubRunner,
        ]);
    }

    public function reprovision(Request $request, GithubRunner $githubRunner)
    {
        $this->authorizeWorkspaceResourceManage($request, $githubRunner);

        if (in_array($githubRunner->status, [GithubRunner::STATUS_PROVISIONING, GithubRunner::STATUS_REMOVING], true)) {
            return back()->with('error', 'A job is already in progress for this runner.');
        }

        $githubRunner->forceFill(['status' => GithubRunner::STATUS_PENDING])->save();
        ProvisionGithubRunnerJob::dispatch($githubRunner->id);

        AuditLog::record('github_runner.reprovision', $githubRunner);

        return back()->with('status', 'Re-provisioning started.');
    }

    public function destroy(Request $request, GithubRunner $githubRunner)
    {
        $this->authorizeWorkspaceResourceManage($request, $githubRunner);

        if ($githubRunner->status === GithubRunner::STATUS_REMOVING) {
            return back()->with('error', 'Removal is already in progress.');
        }

        if ($githubRunner->status === GithubRunner::STATUS_PROVISIONING) {
            return back()->with('error', 'Wait for provisioning to finish before removing.');
        }

        RemoveGithubRunnerJob::dispatch($githubRunner->id);

        return redirect()->route('runners.index')
            ->with('status', 'Runner removal started. GitHub deregistration and systemd cleanup run in the background.');
    }

    /**
     * @return array{github_url: string, owner: ?string, repo: ?string, org: ?string}|null
     */
    private function parseGithubTarget(string $scope, string $rawUrl): ?array
    {
        $raw = trim($rawUrl);
        $raw = preg_replace('#\\.git$#', '', $raw) ?? $raw;

        if (! preg_match('#^(?:https?://)?(?:www\\.)?github\\.com/([^/\\s]+)(?:/([^/\\s]+))?#i', $raw, $m)) {
            return null;
        }

        $first = $m[1];
        $second = isset($m[2]) && $m[2] !== '' ? $m[2] : null;

        if ($scope === GithubRunner::SCOPE_REPO) {
            if ($second === null) {
                return null;
            }

            return [
                'github_url' => 'https://github.com/'.$first.'/'.$second,
                'owner' => $first,
                'repo' => $second,
                'org' => null,
            ];
        }

        // org scope: accept org URL or owner/repo (use owner as org)
        $org = $first;

        return [
            'github_url' => 'https://github.com/'.$org,
            'owner' => null,
            'repo' => null,
            'org' => $org,
        ];
    }

    /**
     * @param  list<string>  $defaultExtras
     * @return list<string>
     */
    private function normalizeLabels(string $raw, array $defaultExtras = []): array
    {
        $parts = preg_split('/[\s,]+/', $raw) ?: [];
        $labels = ['self-hosted', 'linux'];
        foreach ($defaultExtras as $extra) {
            $labels[] = $extra;
        }
        foreach ($parts as $part) {
            $t = trim($part);
            if ($t !== '') {
                $labels[] = Str::lower($t);
            }
        }

        $seen = [];
        $out = [];
        foreach ($labels as $label) {
            $key = Str::lower($label);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $label;
        }

        return $out;
    }
}
