<?php

namespace App\Jobs;

use App\DataTransferObjects\DatabaseMigratePayload;
use App\Models\AuditLog;
use App\Models\DatabaseMigration;
use App\Models\Server;
use App\Services\Executor\ExecutorClient;
use App\Services\PlanLimits;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class RunDatabaseMigrationJob implements ShouldQueue
{
    use Queueable;

    public int $tries   = 1;
    public int $timeout = 3660;

    public function __construct(
        public int $databaseMigrationId,
    ) {}

    public function handle(ExecutorClient $executor): void
    {
        $mig = DatabaseMigration::query()
            ->with(['sourceServer', 'targetServer', 'user'])
            ->find($this->databaseMigrationId);
        if (! $mig) {
            return;
        }

        $limits = PlanLimits::for($mig->user);
        if ($limits->cannot('migration')) {
            $mig->update([
                'status'        => DatabaseMigration::STATUS_FAILED,
                'started_at'    => now(),
                'completed_at'  => now(),
                'error_message' => $limits->upgradeMessage('migration'),
            ]);
            $mig->refresh();
            AuditLog::record('db_migration.blocked_plan', $mig, ['plan' => $limits->planLabel()]);
            return;
        }

        $mig->update([
            'status'        => DatabaseMigration::STATUS_RUNNING,
            'started_at'    => now(),
            'log'           => null,
            'error_message' => null,
        ]);

        AuditLog::record('db_migration.started', $mig, [
            'source_server_id' => $mig->source_server_id,
            'target_server_id' => $mig->target_server_id,
            'engine' => $mig->db_engine,
            'db_name' => $mig->db_name,
        ]);

        try {
            $source = $mig->sourceServer ?: Server::find($mig->source_server_id);
            $target = $mig->targetServer ?: Server::find($mig->target_server_id);
            if (! $source || ! $target) {
                throw new \RuntimeException('Source or target server missing.');
            }

            $payload = DatabaseMigratePayload::from($mig, $source, $target);
            $result  = $executor->migrate($payload);

            $status = $result['status'] ?? 'failed';
            $rawLog = is_string($result['logs'] ?? '') ? ($result['logs'] ?? '') : json_encode($result, JSON_THROW_ON_ERROR);
            $jobId  = $result['job_id'] ?? null;

            $mig->update([
                'executor_job_id' => is_string($jobId) ? $jobId : null,
                'log'             => $rawLog,
                'status'          => $status === 'success' ? DatabaseMigration::STATUS_SUCCESS : DatabaseMigration::STATUS_FAILED,
                'error_message'   => $status === 'success' ? null : ($result['error'] ?? 'Migration failed.'),
                'completed_at'    => now(),
            ]);

            $mig->refresh();
            AuditLog::record($status === 'success' ? 'db_migration.success' : 'db_migration.failed', $mig, []);
        } catch (Throwable $e) {
            Log::error('Database migration failed', [
                'database_migration_id' => $this->databaseMigrationId,
                'exception' => $e->getMessage(),
            ]);

            $mig->update([
                'status'        => DatabaseMigration::STATUS_FAILED,
                'error_message' => $e->getMessage(),
                'completed_at'  => now(),
            ]);

            $mig->refresh();
            AuditLog::record('db_migration.failed', $mig, ['error' => $e->getMessage()]);

            throw $e;
        }
    }
}

