<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\Project;
use App\Services\DeploymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class DeploymentController extends Controller
{
    public function __construct(
        private readonly DeploymentService $deployments,
    ) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        abort_if($project->user_id !== $request->user()->id, 404);

        $items = Deployment::query()
            ->where('project_id', $project->id)
            ->orderByDesc('id')
            ->paginate(30);

        return response()->json($items);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        abort_if($project->user_id !== $request->user()->id, 404);

        $createPath = $request->has('create_deploy_path')
            ? $request->boolean('create_deploy_path')
            : true;

        try {
            $deployment = $this->deployments->queueDeploy($request->user(), $project, 'api', $createPath);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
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
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if($deployment->project_id !== $project->id, 404);

        return response()->json([
            'id'              => $deployment->id,
            'status'          => $deployment->status,
            'deployed_sha'    => $deployment->deployed_sha,
            'is_rollback'     => $deployment->is_rollback,
            'executor_job_id' => $deployment->executor_job_id,
            'log'             => $deployment->log,
            'error_message'   => $deployment->error_message,
            'duration'        => $deployment->duration(),
            'started_at'      => $deployment->started_at,
            'completed_at'    => $deployment->completed_at,
            'created_at'      => $deployment->created_at,
        ]);
    }
}
