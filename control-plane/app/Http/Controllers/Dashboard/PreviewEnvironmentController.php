<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\PreviewEnvironment;
use App\Models\Project;
use App\Services\PlanLimits;
use App\Services\Previews\PreviewNginx;
use App\Services\Previews\PreviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PreviewEnvironmentController extends Controller
{
    public function __construct(private readonly PreviewService $previews) {}

    public function index(Request $request, Project $project): View
    {
        $this->authorizeProjectView($request, $project);

        $active = $project->previewEnvironments()->active()->with('lastDeployment')->orderByDesc('updated_at')->get();
        $recent = $project->previewEnvironments()
            ->where('status', PreviewEnvironment::STATUS_DESTROYED)
            ->orderByDesc('destroyed_at')->limit(10)->get();

        return view('previews.index', [
            'title'       => 'Previews — '.$project->name,
            'project'     => $project,
            'active'      => $active,
            'recent'      => $recent,
            'limits'      => PlanLimits::forProject($project),
            'unavailable' => $this->previews->unavailableReason($project),
            'previewsRoot'=> $project->deploy_path ? $this->previews->previewsRoot($project) : null,
            'defaultTemplate' => trim((string) $project->preview_start_command) === ''
                ? PreviewNginx::staticTemplate()
                : PreviewNginx::proxyTemplate(),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeProjectManage($request, $project);

        $data = $request->validate([
            'previews_enabled'       => ['boolean'],
            'preview_domain'         => [
                'nullable', 'string', 'max:200',
                'regex:/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}$/i',
                Rule::unique('projects', 'preview_domain')->ignore($project->id),
            ],
            'preview_https'          => ['boolean'],
            'preview_inherit_env'    => ['boolean'],
            'preview_env'            => ['nullable', 'string', 'max:20000'],
            'preview_build_commands' => ['nullable', 'string', 'max:10000'],
            'preview_start_command'  => ['nullable', 'string', 'max:2000'],
            'preview_stop_command'   => ['nullable', 'string', 'max:2000'],
            'preview_nginx_template' => ['nullable', 'string', 'max:20000'],
            'preview_ttl_days'       => ['required', 'integer', 'min:1', 'max:90'],
        ], [
            'preview_domain.regex'  => 'Use a hostname like preview.example.com (no scheme, no path).',
            'preview_domain.unique' => 'Another project already uses this preview domain.',
        ]);

        $template = trim((string) ($data['preview_nginx_template'] ?? ''));
        if ($template !== '' && ! str_contains($template, '{{host}}')) {
            return back()->withInput()->withErrors(['preview_nginx_template' => 'The template must contain {{host}}.']);
        }

        $commands = array_values(array_filter(array_map(
            'trim',
            preg_split('/\r\n|\r|\n/', (string) ($data['preview_build_commands'] ?? '')) ?: [],
        ), fn ($c) => $c !== ''));

        $project->update([
            'previews_enabled'       => $request->boolean('previews_enabled'),
            'preview_domain'         => isset($data['preview_domain']) ? strtolower(trim($data['preview_domain'], " .")) : null,
            'preview_https'          => $request->boolean('preview_https'),
            'preview_inherit_env'    => $request->boolean('preview_inherit_env'),
            'preview_env'            => ($data['preview_env'] ?? '') !== '' ? $data['preview_env'] : null,
            'preview_build_commands' => $commands ?: null,
            'preview_start_command'  => ($data['preview_start_command'] ?? '') !== '' ? $data['preview_start_command'] : null,
            'preview_stop_command'   => ($data['preview_stop_command'] ?? '') !== '' ? $data['preview_stop_command'] : null,
            'preview_nginx_template' => $template !== '' ? $template : null,
            'preview_ttl_days'       => (int) $data['preview_ttl_days'],
        ]);

        return back()->with('status', 'Preview settings saved.');
    }

    public function redeploy(Request $request, Project $project, PreviewEnvironment $preview): RedirectResponse
    {
        $this->authorizeProjectDeploy($request, $project);
        abort_if($preview->project_id !== $project->id, 404);

        if (! $preview->isActive() || $preview->status === PreviewEnvironment::STATUS_DESTROYING) {
            return back()->withErrors(['preview' => 'This preview has been removed. Push a commit or reopen the pull request.']);
        }
        if (($reason = $this->previews->unavailableReason($project)) !== null) {
            return back()->withErrors(['preview' => $reason]);
        }

        $this->previews->queueDeploy($preview, 'dashboard', $request->user());

        return back()->with('status', "Redeploying preview #{$preview->pr_number}.");
    }

    public function destroy(Request $request, Project $project, PreviewEnvironment $preview): RedirectResponse
    {
        $this->authorizeProjectDeploy($request, $project);
        abort_if($preview->project_id !== $project->id, 404);

        $this->previews->destroy($preview, 'dashboard', $request->user());

        return back()->with('status', "Removing preview #{$preview->pr_number}.");
    }
}
