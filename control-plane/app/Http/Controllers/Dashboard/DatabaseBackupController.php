<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DatabaseBackup;
use App\Models\Project;
use App\Models\StorageService;
use App\Services\ServerService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Http\Request;

class DatabaseBackupController extends Controller
{
    public function index(Request $request, Project $project)
    {
        abort_if($project->user_id !== $request->user()->id, 404);

        $user            = $request->user();
        $storageServices = StorageService::query()
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                  ->orWhere('team_id', $user->current_team_id);
            })
            ->where('status', 'active')
            ->with('buckets')
            ->get();

        return view('backups.index', [
            'title'           => 'DB Backups — '.$project->name,
            'project'         => $project->loadMissing('server'),
            'backups'         => $project->databaseBackups()->latest()->get(),
            'storageServices' => $storageServices,
        ]);
    }

    public function store(Request $request, Project $project)
    {
        abort_if($project->user_id !== $request->user()->id, 404);

        $data = $request->validate([
            'name'         => ['required', 'string', 'max:100'],
            'db_type'      => ['required', 'in:mysql,mariadb,postgres,sqlite'],
            'db_host'      => ['required', 'string', 'max:255'],
            'db_port'      => ['required', 'string', 'max:10'],
            'db_name'      => ['required', 'string', 'max:255'],
            'db_user'      => ['nullable', 'string', 'max:100'],
            'db_password'  => ['nullable', 'string', 'max:500'],
            'schedule'     => ['required', 'string', 'max:100'],
            'storage_type'       => ['required', 'in:server,s3,storage_service'],
            'storage_path'       => ['required', 'string', 'max:500'],
            's3_bucket'          => ['nullable', 'string', 'max:200'],
            's3_region'          => ['nullable', 'string', 'max:50'],
            's3_key'             => ['nullable', 'string', 'max:500'],
            's3_secret'          => ['nullable', 'string', 'max:500'],
            's3_endpoint'        => ['nullable', 'string', 'max:500'],
            'storage_service_id' => ['nullable', 'integer'],
        ]);

        $project->databaseBackups()->create($data + ['enabled' => true]);

        return back()->with('status', 'Backup configuration saved.');
    }

    public function update(Request $request, Project $project, DatabaseBackup $backup)
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if($backup->project_id !== $project->id, 404);

        $data = $request->validate([
            'name'         => ['required', 'string', 'max:100'],
            'db_type'      => ['required', 'in:mysql,mariadb,postgres,sqlite'],
            'db_host'      => ['required', 'string'],
            'db_port'      => ['required', 'string'],
            'db_name'      => ['required', 'string'],
            'db_user'      => ['nullable', 'string'],
            'db_password'  => ['nullable', 'string'],
            'schedule'     => ['required', 'string'],
            'storage_type'       => ['required', 'in:server,s3,storage_service'],
            'storage_path'       => ['required', 'string'],
            'storage_service_id' => ['nullable', 'integer'],
            's3_bucket'          => ['nullable', 'string'],
            'enabled'            => ['boolean'],
        ]);

        $backup->update($data);
        return back()->with('status', 'Backup updated.');
    }

    public function destroy(Request $request, Project $project, DatabaseBackup $backup)
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if($backup->project_id !== $project->id, 404);

        $backup->delete();
        return back()->with('status', 'Backup deleted.');
    }

    public function runNow(Request $request, Project $project, DatabaseBackup $backup, ServerService $serverService)
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if($backup->project_id !== $project->id, 404);

        try {
            $command = app(\App\Console\Commands\RunDatabaseBackups::class);
            // Trigger via artisan programmatically
            Artisan::call('db-backups:run', ['--backup' => $backup->id]);
            $backup->refresh();
            AuditLog::record('database_backup.run_now', $backup, [
                'ok' => $backup->last_status === 'success',
            ], $request->user());

            return response()->json([
                'ok'     => $backup->last_status === 'success',
                'output' => $backup->last_output,
                'file'   => $backup->last_file,
                'size'   => $backup->lastSizeHuman(),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }
}
