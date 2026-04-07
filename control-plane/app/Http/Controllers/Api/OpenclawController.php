<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Deployment;
use App\Models\OpenclawToken;
use App\Models\Project;
use App\Models\Server;
use App\Services\DeploymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class OpenclawController extends Controller
{
    public function __construct(
        private readonly DeploymentService $deployments,
    ) {}

    private function token(Request $request): OpenclawToken
    {
        /** @var OpenclawToken $token */
        $token = $request->attributes->get('openclaw_token');

        return $token;
    }

    private function requireAbility(OpenclawToken $token, string $ability): void
    {
        abort_unless($token->can($ability), 403);
    }

    public function servers(Request $request): JsonResponse
    {
        $token = $this->token($request);
        $this->requireAbility($token, 'read');

        $items = Server::query()
            ->where('user_id', $token->user_id)
            ->when($token->team_id, fn ($q) => $q->where('team_id', $token->team_id))
            ->orderBy('name')
            ->paginate(50);

        return response()->json($items);
    }

    public function projects(Request $request): JsonResponse
    {
        $token = $this->token($request);
        $this->requireAbility($token, 'read');

        $items = Project::query()
            ->where('user_id', $token->user_id)
            ->when($token->team_id, fn ($q) => $q->where('team_id', $token->team_id))
            ->with('server:id,name,host')
            ->orderBy('name')
            ->paginate(50);

        return response()->json($items);
    }

    public function deployments(Request $request): JsonResponse
    {
        $token = $this->token($request);
        $this->requireAbility($token, 'read');

        $q = Deployment::query()
            ->whereHas('project', function ($qq) use ($token) {
                $qq->where('user_id', $token->user_id);
                if ($token->team_id) {
                    $qq->where('team_id', $token->team_id);
                }
            })
            ->with('project:id,name,team_id,user_id')
            ->orderByDesc('id');

        return response()->json($q->paginate(30));
    }

    public function deploymentShow(Request $request, Deployment $deployment): JsonResponse
    {
        $token = $this->token($request);
        $this->requireAbility($token, 'read');

        $deployment->loadMissing('project');
        abort_if($deployment->project?->user_id !== $token->user_id, 404);
        if ($token->team_id) {
            abort_if($deployment->project?->team_id !== $token->team_id, 404);
        }

        return response()->json([
            'id' => $deployment->id,
            'status' => $deployment->status,
            'project_id' => $deployment->project_id,
            'deployed_sha' => $deployment->deployed_sha,
            'executor_job_id' => $deployment->executor_job_id,
            'log' => $deployment->log,
            'error_message' => $deployment->error_message,
            'started_at' => $deployment->started_at,
            'completed_at' => $deployment->completed_at,
            'created_at' => $deployment->created_at,
        ]);
    }

    public function projectDeploy(Request $request, Project $project): JsonResponse
    {
        $token = $this->token($request);
        $this->requireAbility($token, 'deploy');

        abort_if($project->user_id !== $token->user_id, 404);
        if ($token->team_id) {
            abort_if($project->team_id !== $token->team_id, 404);
        }

        $createPath = $request->has('create_deploy_path')
            ? $request->boolean('create_deploy_path')
            : true;

        try {
            $deployment = $this->deployments->queueDeploy($project->user, $project, 'openclaw', $createPath);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        AuditLog::record('openclaw.deploy.triggered', $deployment, [
            'project_id' => $project->id,
        ], $project->user);

        return response()->json([
            'id' => $deployment->id,
            'status' => $deployment->status,
            'project_id' => $project->id,
        ], 202);
    }
}

