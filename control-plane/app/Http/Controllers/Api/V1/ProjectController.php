<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Models\Project;
use App\Services\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function __construct(
        private readonly ProjectService $projects,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $items = $this->teamAccess($request)
            ->projectsQuery()
            ->with('server:id,name,host')
            ->orderBy('name')
            ->paginate(50);

        return response()->json($items);
    }

    public function store(StoreProjectRequest $request): JsonResponse
    {
        abort_unless($this->teamAccess($request)->canCreateInActiveWorkspace(), 403);

        $user = $request->user();
        $data = $request->validated();

        $server = $this->teamAccess($request)
            ->serversQuery()
            ->where('id', $data['server_id'])
            ->firstOrFail();
        abort_unless($this->teamAccess($request)->canOperateServer($server), 403);

        [$project, $webhookSecret] = $this->projects->create($user, $server, $data);

        return response()->json([
            ...$this->serializeProject($project),
            'meta' => [
                'webhook_url' => url('/api/v1/webhooks/github/'.$project->id),
                'webhook_secret' => $webhookSecret,
            ],
        ], 201);
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProjectView($request, $project);
        $project->load('server:id,name,host,port,ssh_user');

        return response()->json($this->serializeProject($project));
    }

    public function update(UpdateProjectRequest $request, Project $project): JsonResponse
    {
        $this->authorizeProjectManage($request, $project);

        $project = $this->projects->update($project, $request->validated());

        return response()->json($this->serializeProject($project));
    }

    public function destroy(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProjectManage($request, $project);
        $project->delete();

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeProject(Project $project): array
    {
        return [
            'id' => $project->id,
            'server_id' => $project->server_id,
            'name' => $project->name,
            'deployment_type' => $project->deployment_type,
            'repo_url' => $project->repo_url,
            'branch' => $project->branch,
            'upload_path' => $project->upload_path,
            'deploy_path' => $project->deploy_path,
            'build_commands' => $project->build_commands,
            'created_at' => $project->created_at,
            'updated_at' => $project->updated_at,
            'server' => $project->relationLoaded('server') ? $project->server : null,
        ];
    }
}
