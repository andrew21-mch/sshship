<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectEnvironment;
use App\Services\DeploymentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProjectEnvironmentController extends Controller
{
    public function index(Request $request, Project $project)
    {
        $this->authorizeProjectView($request, $project);

        return view('environments.index', [
            'title'        => 'Environments — '.$project->name,
            'project'      => $project,
            'environments' => $project->environments()->with('server')->get(),
            'servers'      => $this->teamAccess($request)->serversQuery()->get(),
        ]);
    }

    public function store(Request $request, Project $project)
    {
        $this->authorizeProjectManage($request, $project);

        $data = $request->validate([
            'name'        => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/'],
            'branch'      => ['nullable', 'string', 'max:100'],
            'server_id'   => ['nullable', 'integer', Rule::in($this->accessibleServerIds($request))],
            'deploy_path' => ['nullable', 'string', 'max:255'],
            'is_default'  => ['boolean'],
        ]);

        if ($request->boolean('is_default')) {
            $project->environments()->update(['is_default' => false]);
        }

        $project->environments()->create($data);

        return back()->with('status', 'Environment created.');
    }

    public function update(Request $request, Project $project, ProjectEnvironment $environment)
    {
        $this->authorizeProjectManage($request, $project);
        abort_if($environment->project_id !== $project->id, 404);

        $data = $request->validate([
            'branch'      => ['nullable', 'string', 'max:100'],
            'server_id'   => ['nullable', 'integer', Rule::in($this->accessibleServerIds($request))],
            'deploy_path' => ['nullable', 'string', 'max:255'],
            'is_default'  => ['boolean'],
        ]);

        if ($request->boolean('is_default')) {
            $project->environments()->where('id', '!=', $environment->id)->update(['is_default' => false]);
        }

        $environment->update($data);

        return back()->with('status', 'Environment updated.');
    }

    public function destroy(Request $request, Project $project, ProjectEnvironment $environment)
    {
        $this->authorizeProjectManage($request, $project);
        abort_if($environment->project_id !== $project->id, 404);

        $environment->delete();

        return back()->with('status', 'Environment deleted.');
    }

    public function deploy(Request $request, Project $project, ProjectEnvironment $environment, DeploymentService $deployments)
    {
        $this->authorizeProjectDeploy($request, $project);
        abort_if($environment->project_id !== $project->id, 404);

        $createPath = $request->has('create_deploy_path')
            ? $request->boolean('create_deploy_path')
            : true;

        try {
            $deployment = $deployments->queueDeploy($request->user(), $project, 'environment', $createPath, $environment);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'id'       => $deployment->id,
            'view_url' => route('deployments.show', [$project->id, $deployment->id]),
        ], 201);
    }

    /** Only servers in the caller's workspace may host an environment. @return list<int> */
    private function accessibleServerIds(Request $request): array
    {
        return $this->teamAccess($request)->serversQuery()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
