<?php

namespace App\Console\Commands;

use App\Models\Team;
use Illuminate\Console\Command;

class EnforcePlanGrace extends Command
{
    protected $signature = 'billing:grace-enforce {--days=30}';
    protected $description = 'Set grace windows for expired paid plans and enforce post-grace downgrade.';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $days = max(1, min(180, $days));

        $now = now();

        // 1) For paid plans that have expired but have no grace window, start grace.
        $startCount = Team::query()
            ->where('plan', '!=', 'free')
            ->whereNotNull('plan_expires_at')
            ->where('plan_expires_at', '<', $now)
            ->whereNull('plan_grace_ends_at')
            ->update([
                'plan_grace_ends_at' => $now->copy()->addDays($days),
            ]);

        // 2) After grace ends, normalize to Free (limits already apply via PlanLimits once expired).
        $enforcedCount = Team::query()
            ->where('plan', '!=', 'free')
            ->whereNotNull('plan_expires_at')
            ->where('plan_expires_at', '<', $now)
            ->whereNotNull('plan_grace_ends_at')
            ->where('plan_grace_ends_at', '<', $now)
            ->update([
                'plan' => 'free',
                'plan_expires_at' => null,
                'plan_grace_ends_at' => null,
            ]);

        $this->info("Grace started={$startCount}, enforced={$enforcedCount}");
        return self::SUCCESS;
    }
}

