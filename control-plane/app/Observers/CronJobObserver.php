<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\CronJob;
use App\Support\AuditMeta;

class CronJobObserver
{
    public function created(CronJob $job): void
    {
        AuditLog::record('cron_job.created', $job, [
            'schedule' => $job->schedule,
            'command'  => $job->command,
        ]);
    }

    public function updated(CronJob $job): void
    {
        $changes = AuditMeta::modelChanges($job, [
            'last_run_at', 'last_status', 'last_output', 'updated_at',
        ]);
        if ($changes === []) {
            return;
        }
        AuditLog::record('cron_job.updated', $job, ['changes' => $changes]);
    }

    public function deleted(CronJob $job): void
    {
        AuditLog::record('cron_job.deleted', $job, [
            'schedule' => $job->schedule,
        ]);
    }
}
