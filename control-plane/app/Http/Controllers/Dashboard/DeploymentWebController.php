<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Deployment;
use App\Models\Project;
use App\Services\DeploymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DeploymentWebController extends Controller
{
    public function __construct(private readonly DeploymentService $deployments) {}

    public function index(Request $request)
    {
        $deployments = Deployment::query()
            ->whereHas('project', fn ($q) => $q->where('user_id', $request->user()->id))
            ->with('project:id,name')
            ->latest('id')
            ->paginate(25);

        return view('deployments.index', [
            'title'       => 'All deployments',
            'deployments' => $deployments,
        ]);
    }

    public function status(Request $request, Project $project, Deployment $deployment): JsonResponse
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if($deployment->project_id !== $project->id, 404);

        return response()->json([
            'id'     => $deployment->id,
            'status' => $deployment->status,
            'log'    => $deployment->log,
            'sha'    => $deployment->deployed_sha,
        ]);
    }

    public function show(Request $request, Project $project, Deployment $deployment)
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if($deployment->project_id !== $project->id, 404);

        $deployment->load('rolledBackTo');

        return view('deployments.show', [
            'title'      => 'Deployment #'.$deployment->id,
            'project'    => $project,
            'deployment' => $deployment,
        ]);
    }

    /** SSE stream — pushes log + status until deployment finishes */
    public function stream(Request $request, Project $project, Deployment $deployment): StreamedResponse
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if($deployment->project_id !== $project->id, 404);

        return response()->stream(function () use ($deployment): void {
            $lastLog = '';
            $ticks   = 0;
            $maxTicks = 600; // 10 min cap (600 × 1s)

            while ($ticks++ < $maxTicks) {
                // Re-fetch the latest state
                $deployment->refresh();

                $currentLog = $deployment->log ?? '';
                $status     = $deployment->status;

                // Always send on first tick or when log changed
                if ($ticks === 1 || $currentLog !== $lastLog) {
                    $payload = json_encode([
                        'status' => $status,
                        'log'    => $currentLog,
                        'sha'    => $deployment->deployed_sha,
                    ]);
                    echo "data: {$payload}\n\n";
                    ob_flush();
                    flush();
                    $lastLog = $currentLog;
                }

                // Send a keep-alive comment every 15s to prevent proxy timeouts
                if ($ticks % 15 === 0) {
                    echo ": keep-alive\n\n";
                    ob_flush();
                    flush();
                }

                // Stop streaming once the deployment reaches a terminal state
                if (in_array($status, [Deployment::STATUS_SUCCESS, Deployment::STATUS_FAILED, 'cancelled'], true)) {
                    break;
                }

                sleep(1);
            }
        }, 200, [
            'Content-Type'      => 'text/event-stream',
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no', // disable nginx buffering
            'Connection'        => 'keep-alive',
        ]);
    }

    public function rollback(Request $request, Project $project, Deployment $deployment): JsonResponse
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if($deployment->project_id !== $project->id, 404);

        try {
            $newDeployment = $this->deployments->queueRollback($request->user(), $project, $deployment);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'id'         => $newDeployment->id,
            'status'     => $newDeployment->status,
            'view_url'   => route('deployments.show', [$project->id, $newDeployment->id]),
        ], 201);
    }
}
