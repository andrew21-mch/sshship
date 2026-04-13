<?php

namespace App\Jobs;

use App\DataTransferObjects\MigratePayload;
use App\Models\AuditLog;
use App\Models\Migration;
use App\Models\Project;
use App\Models\Server;
use App\Services\Executor\ExecutorClient;
use App\Services\PlanLimits;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class RunMigrationJob implements ShouldQueue
{
    use Queueable;

    public int $tries   = 1;
    public int $timeout = 3660;

    public function __construct(
        public int $migrationId,
    ) {}

    public function handle(ExecutorClient $executor): void
    {
        $migration = Migration::query()
            ->with(['project', 'sourceServer', 'targetServer', 'user'])
            ->find($this->migrationId);
        if (! $migration) {
            return;
        }

        $project = $migration->project;
        if ($project && $project->user) {
            $limits = PlanLimits::forProject($project);
            if ($limits->cannot('migration')) {
                $migration->update([
                    'status'        => Migration::STATUS_FAILED,
                    'started_at'    => now(),
                    'completed_at'  => now(),
                    'error_message' => $limits->upgradeMessage('migration'),
                ]);
                $migration->refresh();
                AuditLog::record('migration.blocked_plan', $migration, ['plan' => $limits->planLabel()]);
                return;
            }
        }

        $migration->update([
            'status'        => Migration::STATUS_RUNNING,
            'started_at'    => now(),
            'log'           => null,
            'error_message' => null,
        ]);

        AuditLog::record('migration.started', $migration, [
            'project' => $migration->project?->name,
            'source_server_id' => $migration->source_server_id,
            'target_server_id' => $migration->target_server_id,
        ]);

        try {
            $source = $migration->sourceServer ?: Server::find($migration->source_server_id);
            $target = $migration->targetServer ?: Server::find($migration->target_server_id);
            if (! $source || ! $target) {
                throw new \RuntimeException('Source or target server missing.');
            }

            $payload = MigratePayload::from($migration, $source, $target);
            $result  = $executor->migrate($payload);

            $status = $result['status'] ?? 'failed';
            $rawLog = is_string($result['logs'] ?? '') ? ($result['logs'] ?? '') : json_encode($result, JSON_THROW_ON_ERROR);
            $jobId  = $result['job_id'] ?? null;

            $migration->update([
                'executor_job_id' => is_string($jobId) ? $jobId : null,
                'log'             => $rawLog,
                'status'          => $status === 'success' ? Migration::STATUS_SUCCESS : Migration::STATUS_FAILED,
                'error_message'   => $status === 'success' ? null : ($result['error'] ?? 'Migration failed.'),
                'completed_at'    => now(),
            ]);

            $migration->refresh();
            AuditLog::record(
                $status === 'success' ? 'migration.success' : 'migration.failed',
                $migration,
                []
            );
        } catch (Throwable $e) {
            Log::error('Migration failed', [
                'migration_id' => $this->migrationId,
                'exception' => $e->getMessage(),
            ]);

            $migration->update([
                'status'        => Migration::STATUS_FAILED,
                'error_message' => $e->getMessage(),
                'completed_at'  => now(),
            ]);

            $migration->refresh();
            AuditLog::record('migration.failed', $migration, ['error' => $e->getMessage()]);

            throw $e;
        }
    }
}

