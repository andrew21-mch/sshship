<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\ServerAlertRule;
use App\Support\AuditMeta;

class ServerAlertRuleObserver
{
    public function created(ServerAlertRule $rule): void
    {
        AuditLog::record('alert_rule.created', $rule, [
            'metric'   => $rule->metric,
            'operator' => $rule->operator,
            'threshold'=> $rule->threshold,
        ]);
    }

    public function updated(ServerAlertRule $rule): void
    {
        $changes = AuditMeta::modelChanges($rule, ['last_alerted_at', 'updated_at']);
        if ($changes === []) {
            return;
        }
        AuditLog::record('alert_rule.updated', $rule, ['changes' => $changes]);
    }

    public function deleted(ServerAlertRule $rule): void
    {
        AuditLog::record('alert_rule.deleted', $rule, [
            'metric' => $rule->metric,
        ]);
    }
}
