<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\ProjectEnvVar;
use App\Support\AuditMeta;

class ProjectEnvVarObserver
{
    public function created(ProjectEnvVar $var): void
    {
        AuditLog::record('env_var.created', $var, [
            'key'            => $var->key,
            'environment_id' => $var->environment_id,
        ]);
    }

    public function updated(ProjectEnvVar $var): void
    {
        $raw = $var->getChanges();
        $changes = AuditMeta::modelChanges($var, ['value']);
        if (array_key_exists('value', $raw)) {
            $changes['value'] = '[redacted]';
        }
        if ($changes === []) {
            return;
        }
        AuditLog::record('env_var.updated', $var, ['changes' => $changes]);
    }

    public function deleted(ProjectEnvVar $var): void
    {
        AuditLog::record('env_var.deleted', $var, [
            'key'            => $var->key,
            'environment_id' => $var->environment_id,
        ]);
    }
}
