<?php

namespace App\Console\Commands;

use App\Models\CronJob;
use App\Services\ServerService;
use Cron\CronExpression;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RunCronJobs extends Command
{
    protected $signature   = 'cron-jobs:run';
    protected $description = 'Evaluate all enabled project cron jobs and run any that are due.';

    public function handle(ServerService $serverService): int
    {
        $now  = now();
        $jobs = CronJob::query()
            ->where('enabled', true)
            ->with('project.server')
            ->get();

        $ran = 0;

        foreach ($jobs as $job) {
            try {
                $cron = new CronExpression($job->schedule);
            } catch (\Throwable $e) {
                Log::warning("CronJob #{$job->id} has invalid schedule: {$job->schedule}", [
                    'error' => $e->getMessage(),
                ]);
                continue;
            }

            if ($job->last_run_at && $job->last_run_at->gte($now->copy()->startOfMinute())) {
                continue;
            }

            if (! $cron->isDue($now, config('app.timezone', 'UTC'))) {
                continue;
            }

            $server = $job->project?->server;
            if (! $server) {
                Log::warning("CronJob #{$job->id} skipped: project has no server.");
                continue;
            }

            try {
                $result = $serverService->execScript(
                    $server,
                    "cd {$job->project->deploy_path} && {$job->command}"
                );

                $job->update([
                    'last_run_at' => $now,
                    'last_status' => $result['ok'] ? 'success' : 'failed',
                    'last_output' => substr($result['output'] ?? $result['message'] ?? '', 0, 4000),
                ]);

                $ran++;
            } catch (\Throwable $e) {
                Log::warning("CronJob #{$job->id} execution error: {$e->getMessage()}");
                $job->update([
                    'last_run_at' => $now,
                    'last_status' => 'failed',
                    'last_output' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Ran {$ran} cron job(s).");
        return self::SUCCESS;
    }
}
