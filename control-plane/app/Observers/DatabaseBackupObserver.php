<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\DatabaseBackup;
use App\Support\AuditMeta;

class DatabaseBackupObserver
{
    public function created(DatabaseBackup $backup): void
    {
        AuditLog::record('database_backup.created', $backup, [
            'name' => $backup->name,
        ]);
    }

    public function updated(DatabaseBackup $backup): void
    {
        $changes = AuditMeta::modelChanges($backup, [
            'last_run_at', 'last_status', 'last_file', 'last_size_bytes', 'last_output', 'updated_at',
        ]);
        if ($changes === []) {
            return;
        }
        AuditLog::record('database_backup.updated', $backup, ['changes' => $changes]);
    }

    public function deleted(DatabaseBackup $backup): void
    {
        AuditLog::record('database_backup.deleted', $backup, [
            'name' => $backup->name,
        ]);
    }
}
