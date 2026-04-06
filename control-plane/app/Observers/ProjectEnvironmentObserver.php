<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\ProjectEnvironment;
use App\Support\AuditMeta;

class ProjectEnvironmentObserver
{
    public function created(ProjectEnvironment $environment): void
    {
        AuditLog::record('environment.created', $environment, [
            'name'    => $environment->name,
            'branch'  => $environment->branch,
            'default' => (bool) $environment->is_default,
        ]);
    }

    public function updated(ProjectEnvironment $environment): void
    {
        $changes = AuditMeta::modelChanges($environment);
        if ($changes === []) {
            return;
        }
        AuditLog::record('environment.updated', $environment, ['changes' => $changes]);
    }

    public function deleted(ProjectEnvironment $environment): void
    {
        AuditLog::record('environment.deleted', $environment, [
            'name' => $environment->name,
        ]);
    }
}
