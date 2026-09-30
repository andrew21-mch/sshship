<?php

namespace App\Console\Commands;

use App\Services\AlertEmailDigest;
use App\Services\OnCall\OnCallAlertRouter;
use Illuminate\Console\Command;

class EscalateOnCallAlerts extends Command
{
    protected $signature = 'on-call:escalate';

    protected $description = 'Escalate open on-call critical alerts from primary to backup after the configured delay.';

    public function handle(OnCallAlertRouter $router, AlertEmailDigest $digest): int
    {
        $count = $router->escalateDue($digest);
        $digest->flush();

        if ($count > 0) {
            $this->info("Escalated {$count} on-call alert(s) to backup.");
        }

        return self::SUCCESS;
    }
}
