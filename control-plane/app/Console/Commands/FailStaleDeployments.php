<?php

namespace App\Console\Commands;

use App\Models\Deployment;
use Illuminate\Console\Command;

/**
 * A deployment stuck in "running" past the job timeout means the worker died mid-deploy.
 * Mark it failed so the UI is honest and new deploys aren't confused by it.
 */
class FailStaleDeployments extends Command
{
    protected $signature = 'deployments:fail-stale';
    protected $description = 'Fail deployments stuck in running/queued after their worker died.';

    public function handle(): int
    {
        $runningCutoff = now()->subSeconds((int) config('executor.timeout_seconds', 3600) + 900);

        $running = Deployment::query()
            ->where('status', Deployment::STATUS_RUNNING)
            ->where('started_at', '<', $runningCutoff)
            ->update([
                'status' => Deployment::STATUS_FAILED,
                'completed_at' => now(),
                'error_message' => 'Deployment was interrupted (worker stopped before it finished). Please deploy again.',
            ]);

        $queued = Deployment::query()
            ->where('status', Deployment::STATUS_QUEUED)
            ->where('created_at', '<', now()->subHours(4))
            ->update([
                'status' => Deployment::STATUS_FAILED,
                'completed_at' => now(),
                'error_message' => 'Deployment never started — check that the queue worker is running.',
            ]);

        $this->info("stale running={$running} queued={$queued}");

        return self::SUCCESS;
    }
}
