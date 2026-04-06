<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CronJob;
use App\Models\Project;
use App\Services\ServerService;
use Illuminate\Http\Request;

class CronJobController extends Controller
{
    public function index(Request $request, Project $project)
    {
        abort_if($project->user_id !== $request->user()->id, 404);

        return view('cron-jobs.index', [
            'title'   => 'Cron jobs — '.$project->name,
            'project' => $project,
            'jobs'    => $project->cronJobs()->latest()->get(),
        ]);
    }

    public function store(Request $request, Project $project)
    {
        abort_if($project->user_id !== $request->user()->id, 404);

        $data = $request->validate([
            'name'     => ['required', 'string', 'max:100'],
            'schedule' => ['required', 'string', 'max:100'],
            'command'  => ['required', 'string', 'max:2000'],
            'enabled'  => ['boolean'],
        ]);

        $project->cronJobs()->create([
            'name'     => $data['name'],
            'schedule' => $data['schedule'],
            'command'  => $data['command'],
            'enabled'  => $request->boolean('enabled', true),
        ]);

        return back()->with('status', 'Cron job created.');
    }

    public function update(Request $request, Project $project, CronJob $cronJob)
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if($cronJob->project_id !== $project->id, 404);

        $data = $request->validate([
            'name'     => ['required', 'string', 'max:100'],
            'schedule' => ['required', 'string', 'max:100'],
            'command'  => ['required', 'string', 'max:2000'],
            'enabled'  => ['boolean'],
        ]);

        $cronJob->update([
            'name'     => $data['name'],
            'schedule' => $data['schedule'],
            'command'  => $data['command'],
            'enabled'  => $request->boolean('enabled', true),
        ]);

        return back()->with('status', 'Cron job updated.');
    }

    public function destroy(Request $request, Project $project, CronJob $cronJob)
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if($cronJob->project_id !== $project->id, 404);

        $cronJob->delete();

        return back()->with('status', 'Cron job deleted.');
    }

    /** Run a cron job immediately on demand */
    public function runNow(Request $request, Project $project, CronJob $cronJob, ServerService $serverService)
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if($cronJob->project_id !== $project->id, 404);

        $server = $project->server;
        if (! $server) {
            return response()->json(['error' => 'No server attached to this project.'], 422);
        }

        try {
            $result = $serverService->execScript($server, "cd {$project->deploy_path} && {$cronJob->command}");
            $cronJob->update([
                'last_run_at'  => now(),
                'last_status'  => $result['ok'] ? 'success' : 'failed',
                'last_output'  => $result['output'] ?? $result['message'] ?? '',
            ]);
            AuditLog::record('cron_job.run_now', $cronJob, [
                'ok' => (bool) ($result['ok'] ?? false),
            ], $request->user());

            return response()->json([
                'ok'     => $result['ok'],
                'output' => $cronJob->last_output,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
}
