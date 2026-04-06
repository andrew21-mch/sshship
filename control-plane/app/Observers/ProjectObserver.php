<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\Project;
use App\Support\AuditMeta;

class ProjectObserver
{
    public function created(Project $project): void
    {
        AuditLog::record('project.created', $project, [
            'name'            => $project->name,
            'deployment_type' => $project->deployment_type,
        ]);
    }

    public function updated(Project $project): void
    {
        $ignore = [
            'updated_at',
            'health_check_status',
            'health_check_checked_at',
            'ssl_expires_at',
            'ssl_checked_at',
            'upload_path',
        ];
        $changes = AuditMeta::modelChanges($project, $ignore);
        if ($changes === []) {
            return;
        }
        AuditLog::record('project.updated', $project, ['changes' => $changes]);
    }

    public function deleted(Project $project): void
    {
        AuditLog::record('project.deleted', $project, [
            'name'            => $project->name,
            'deployment_type' => $project->deployment_type,
        ]);
    }
}
