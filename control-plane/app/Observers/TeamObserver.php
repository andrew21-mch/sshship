<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\Team;
use App\Support\AuditMeta;

class TeamObserver
{
    public function created(Team $team): void
    {
        AuditLog::record('team.created', $team, ['name' => $team->name]);
    }

    public function updated(Team $team): void
    {
        $changes = AuditMeta::modelChanges($team, [
            'updated_at', 'stripe_id', 'pm_type', 'pm_last_four',
            'deployments_this_month', 'deployments_month',
        ]);
        if ($changes === []) {
            return;
        }
        AuditLog::record('team.updated', $team, ['changes' => $changes]);
    }

    public function deleted(Team $team): void
    {
        AuditLog::record('team.deleted', $team, ['name' => $team->name]);
    }
}
