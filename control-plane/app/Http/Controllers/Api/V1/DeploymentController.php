<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\Project;
use App\Services\DeploymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class DeploymentController extends Controller
{
    public function __construct(
        private readonly DeploymentService $deployments,
    ) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProjectView($request, $project);

        $items = Deployment::query()
            ->where('project_id', $project->id)
            ->orderByDesc('id')
            ->paginate(30);

        return response()->json($items);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProjectDeploy($request, $project);

        $createPath = $request->has('create_deploy_path')
            ? $request->boolean('create_deploy_path')
            : true;

        try {
            $deployment = $this->deployments->queueDeploy($request->user(), $project, 'api', $createPath);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            $rid = (string) str()->uuid();
            Log::error('API deployment trigger failed', [
                'request_id' => $rid,
                'project_id' => $project->id,
                'user_id' => $request->user()?->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Deployment trigger failed.',
                'request_id' => $rid,
                'error' => $e->getMessage(),
            ], 500);
        }

        return response()->json([
            'id'         => $deployment->id,
            'status'     => $deployment->status,
            'project_id' => $project->id,
            'url'        => url("/projects/{$project->id}/deployments/{$deployment->id}"),
        ], 202);
    }

    public function show(Request $request, Project $project, Deployment $deployment): JsonResponse
    {
        $this->authorizeProjectView($request, $project);
        abort_if($deployment->project_id !== $project->id, 404);

        return response()->json([
            'id'              => $deployment->id,
            'status'          => $deployment->status,
            'deployed_sha'    => $deployment->deployed_sha,
            'is_rollback'     => $deployment->is_rollback,
            'executor_job_id' => $deployment->executor_job_id,
            'log'             => $this->deployments->logFrom($deployment)['chunk'], // live while running
            'error_message'   => $deployment->error_message,
            'duration'        => $deployment->duration(),
            'started_at'      => $deployment->started_at,
            'completed_at'    => $deployment->completed_at,
            'created_at'      => $deployment->created_at,
        ]);
    }
}
