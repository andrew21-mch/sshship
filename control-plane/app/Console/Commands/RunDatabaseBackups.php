<?php

namespace App\Console\Commands;

use App\Models\DatabaseBackup;
use App\Services\NotificationService;
use App\Services\ServerService;
use Cron\CronExpression;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RunDatabaseBackups extends Command
{
    protected $signature   = 'db-backups:run {--backup= : Run a specific backup ID}';
    protected $description = 'Run scheduled database backups via SSH.';

    public function handle(ServerService $serverService, NotificationService $notifications): int
    {
        $now = now();

        $query = DatabaseBackup::query()->where('enabled', true)->with('project.server', 'server', 'storageService');
        if ($id = $this->option('backup')) {
            $query->where('id', $id);
        }

        $backups = $query->get();
        $ran = 0;

        foreach ($backups as $backup) {
            if (! $this->option('backup')) {
                try {
                    $cron = new CronExpression($backup->schedule);
                } catch (\Throwable $e) {
                    Log::warning("DB backup #{$backup->id} has invalid schedule: {$backup->schedule}", [
                        'error' => $e->getMessage(),
                    ]);
                    continue;
                }

                if ($this->alreadyRanCurrentCronSlot($backup, $cron, $now)) {
                    continue;
                }

                if (! $cron->isDue($now, $this->scheduleTimezone())) {
                    continue;
                }
            }

            $server = $backup->targetServer();
            if (! $server) {
                Log::warning("DB backup #{$backup->id} skipped: no server attached.");
                continue;
            }

            $script = $this->buildScript($backup);

            try {
                $result = $serverService->execScript($server, $script);
                $output = trim($result['output'] ?? '');

                // Extract file size from last line "SIZE=<bytes>"
                $sizeBytes = null;
                if (preg_match('/SIZE=(\d+)/', $output, $m)) {
                    $sizeBytes = (int) $m[1];
                }
                // Extract filename from "FILE=<path>"
                $file = null;
                if (preg_match('/FILE=(.+)/', $output, $m)) {
                    $file = trim($m[1]);
                }

                $backup->update([
                    'last_run_at'     => $now,
                    'last_status'     => $result['ok'] ? 'success' : 'failed',
                    'last_file'       => $file,
                    'last_size_bytes' => $sizeBytes,
                    'last_output'     => substr($output, 0, 4000),
                ]);
                $notifications->notifyDatabaseBackup($backup->fresh());

                $status = $result['ok'] ? '[ok]' : '[FAIL]';
                $this->line("  {$status} #{$backup->id} {$backup->name}");
                $ran++;
            } catch (\Throwable $e) {
                Log::warning("DB backup #{$backup->id} failed: {$e->getMessage()}");
                $backup->update([
                    'last_run_at'  => $now,
                    'last_status'  => 'failed',
                    'last_output'  => $e->getMessage(),
                ]);
                $notifications->notifyDatabaseBackup($backup->fresh());
            }
        }

        $this->info("Ran {$ran} backup(s).");
        return self::SUCCESS;
    }

    private function buildScript(DatabaseBackup $backup): string
    {
        $path     = rtrim($backup->storage_path, '/');
        $date     = date('Y-m-d_H-i-s');
        $safeName = preg_replace('/[^a-z0-9_-]/i', '_', $backup->db_name);
        $file     = "{$path}/{$safeName}_{$date}";
        $password = $backup->db_password ?? '';

        $dump = match ($backup->db_type) {
            'mysql', 'mariadb' => $this->mysqlDump($backup, $file, $password),
            'postgres'         => $this->postgresDump($backup, $file),
            'sqlite'           => $this->sqliteDump($backup, $file),
            default            => "echo 'Unknown db_type: {$backup->db_type}'; exit 1",
        };

        $s3Upload = '';
        $usesS3   = $backup->storage_type === 's3' || $backup->storage_type === 'storage_service';

        if ($usesS3 && $backup->s3_bucket) {
            // When using a StackPilot storage service, pull credentials from it
            if ($backup->storage_type === 'storage_service' && $backup->storageService) {
                $svc    = $backup->storageService;
                $key    = $svc->access_key ?? '';
                $secret = $svc->secret_key ?? '';
                $region = 'us-east-1';
                $bucket = $backup->s3_bucket;
                $endpoint = rtrim($svc->endpoint_url ?? '', '/');
            } else {
                $key      = $backup->s3_key ?? '';
                $secret   = $backup->s3_secret ?? '';
                $region   = $backup->s3_region ?? 'us-east-1';
                $bucket   = $backup->s3_bucket;
                $endpoint = $backup->s3_endpoint ? rtrim($backup->s3_endpoint, '/') : '';
            }

            // Path-style URL for MinIO / custom endpoint; virtual-hosted for AWS
            if ($endpoint !== '') {
                $uploadUrl = "{$endpoint}/{$bucket}/{$safeName}_{$date}.gz";
                $hostHeader = parse_url($endpoint, PHP_URL_HOST) . ':' . (parse_url($endpoint, PHP_URL_PORT) ?? '');
                $resource   = "/{$bucket}/{$safeName}_{$date}.gz";
            } else {
                $uploadUrl  = "https://{$bucket}.s3.{$region}.amazonaws.com/{$safeName}_{$date}.gz";
                $hostHeader = "{$bucket}.s3.{$region}.amazonaws.com";
                $resource   = "/{$bucket}/{$safeName}_{$date}.gz";
            }

            $s3Upload = <<<BASH

# Upload to S3-compatible storage using curl
CONTENT_TYPE="application/octet-stream"
DATE=\$(date -u +"%a, %d %b %Y %T GMT")
SIGN=\$(echo -en "PUT\n\n\${CONTENT_TYPE}\n\${DATE}\n{$resource}" | openssl sha1 -hmac "{$secret}" -binary | base64)
curl -sS -X PUT "{$uploadUrl}" \
  -H "Host: {$hostHeader}" \
  -H "Date: \${DATE}" \
  -H "Content-Type: \${CONTENT_TYPE}" \
  -H "Authorization: AWS {$key}:\${SIGN}" \
  --data-binary @"\${FILE}" && echo "S3 upload OK"
BASH;
        }

        return <<<BASH
set -euo pipefail
mkdir -p {$path}
{$dump}
echo "FILE=\${FILE}"
SIZE=\$(stat -c%s "\${FILE}" 2>/dev/null || echo 0)
echo "SIZE=\${SIZE}"
{$s3Upload}
# Prune backups older than 30 days
find {$path} -name '{$safeName}_*.gz' -mtime +30 -delete 2>/dev/null || true
BASH;
    }

    private function mysqlDump(DatabaseBackup $b, string $file, string $password): string
    {
        $passFlag = $password ? "-p".escapeshellarg($password) : '';
        $user     = $b->db_user ? "-u ".escapeshellarg($b->db_user) : '';
        return <<<BASH
FILE="{$file}.sql.gz"
mysqldump -h {$b->db_host} -P {$b->db_port} {$user} {$passFlag} {$b->db_name} | gzip > "\${FILE}"
BASH;
    }

    private function postgresDump(DatabaseBackup $b, string $file): string
    {
        $user = $b->db_user ? $b->db_user : 'postgres';
        return <<<BASH
FILE="{$file}.sql.gz"
PGPASSWORD={$b->db_password} pg_dump -h {$b->db_host} -p {$b->db_port} -U {$user} {$b->db_name} | gzip > "\${FILE}"
BASH;
    }

    private function sqliteDump(DatabaseBackup $b, string $file): string
    {
        return <<<BASH
FILE="{$file}.sqlite.gz"
gzip -c {$b->db_name} > "\${FILE}"
BASH;
    }

    private function scheduleTimezone(): string
    {
        return (string) config('app.timezone', 'UTC');
    }

    private function alreadyRanCurrentCronSlot(DatabaseBackup $backup, CronExpression $cron, \Carbon\Carbon $now): bool
    {
        if (! $backup->last_run_at) {
            return false;
        }

        try {
            $slot = \Carbon\Carbon::instance(
                $cron->getPreviousRunDate($now, 0, true, $this->scheduleTimezone())
            );
        } catch (\Throwable) {
            return $backup->last_run_at->gte($now->copy()->startOfMinute());
        }

        return $backup->last_run_at->gte($slot);
    }
}
