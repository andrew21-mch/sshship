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

        /** @var \Illuminate\Database\Eloquent\Collection<int, DatabaseBackup> $backups */
        $backups = $query->get();
        $ran = 0;

        foreach ($backups as $backup) {
            /** @var DatabaseBackup $backup */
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

        $dump = match ($backup->db_type) {
            'mysql', 'mariadb' => $this->mysqlDump($backup, $file),
            'postgres'         => $this->postgresDump($backup, $file),
            'sqlite'           => $this->sqliteDump($backup, $file),
            default            => 'echo '.escapeshellarg('Unknown db_type: '.$backup->db_type).'; exit 1',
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
                $host = (string) (parse_url($endpoint, PHP_URL_HOST) ?? '');
                $port = parse_url($endpoint, PHP_URL_PORT);
                $hostHeader = $port ? "{$host}:{$port}" : $host;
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
SIGN=\$(echo -en "PUT\n\n\${CONTENT_TYPE}\n\${DATE}\n{$resource}" | openssl sha1 -hmac {$this->shellArg((string) $secret)} -binary | base64)
curl -sS -X PUT {$this->shellArg($uploadUrl)} \
  -H "Host: {$hostHeader}" \
  -H "Date: \${DATE}" \
  -H "Content-Type: \${CONTENT_TYPE}" \
  -H "Authorization: AWS {$key}:\${SIGN}" \
  --data-binary @"\${FILE}" && echo "S3 upload OK"
BASH;
        }

        return <<<BASH
set -euo pipefail
mkdir -p {$this->shellArg($path)}
{$dump}
echo "FILE=\${FILE}"
SIZE=\$(stat -c%s "\${FILE}" 2>/dev/null || echo 0)
echo "SIZE=\${SIZE}"
{$s3Upload}
# Prune backups older than 30 days
find {$this->shellArg($path)} -name {$this->shellArg($safeName.'_*'.'.gz')} -mtime +30 -delete 2>/dev/null || true
BASH;
    }

    private function mysqlDump(DatabaseBackup $b, string $file): string
    {
        if (in_array($b->execution_mode ?: 'direct', ['docker_container', 'docker_compose'], true) && ($b->docker_env_mode ?? 'auto') === 'env_keys') {
            $userKey = is_string($b->docker_env_user_key) ? trim($b->docker_env_user_key) : '';
            $passKey = is_string($b->docker_env_password_key) ? trim($b->docker_env_password_key) : '';
            $dbKey = is_string($b->docker_env_db_key) ? trim($b->docker_env_db_key) : '';

            $assign = [];
            if ($userKey !== '') $assign[] = 'DB_USER="$(printenv '.escapeshellarg($userKey).' 2>/dev/null || true)"';
            if ($passKey !== '') $assign[] = 'MYSQL_PWD="$(printenv '.escapeshellarg($passKey).' 2>/dev/null || true)"';
            if ($dbKey !== '') $assign[] = 'DB_NAME="$(printenv '.escapeshellarg($dbKey).' 2>/dev/null || true)"';

            $command = trim(implode("\n", array_filter([
                ...$assign,
                trim(implode(' ', array_filter([
                    'mysqldump',
                    '--single-transaction',
                    '--quick',
                    '--routines',
                    '--triggers',
                    '--hex-blob',
                    $this->optionalFlag('-h', $b->db_host),
                    $this->optionalFlag('-P', $b->db_port),
                    $userKey !== '' ? '-u "$DB_USER"' : ($b->db_user ? '-u '.$this->shellArg((string) $b->db_user) : null),
                    $dbKey !== '' ? '"$DB_NAME"' : $this->shellArg((string) $b->db_name),
                ]))),
            ])));

            $runner = $this->wrapCommandForExecutionMode($b, $command);

            return <<<BASH
FILE={$this->shellArg("{$file}.sql.gz")}
{$runner} | gzip -9 > "\${FILE}"
BASH;
        }

        $command = trim(implode(' ', array_filter([
            $b->db_password ? 'MYSQL_PWD='.$this->shellArg((string) $b->db_password) : null,
            'mysqldump',
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--hex-blob',
            $this->optionalFlag('-h', $b->db_host),
            $this->optionalFlag('-P', $b->db_port),
            $b->db_user ? '-u '.$this->shellArg((string) $b->db_user) : null,
            $this->shellArg((string) $b->db_name),
        ])));

        $runner = $this->wrapCommandForExecutionMode($b, $command);

        return <<<BASH
FILE={$this->shellArg("{$file}.sql.gz")}
{$runner} | gzip -9 > "\${FILE}"
BASH;
    }

    private function postgresDump(DatabaseBackup $b, string $file): string
    {
        if (in_array($b->execution_mode ?: 'direct', ['docker_container', 'docker_compose'], true)) {
            if (($b->docker_env_mode ?? 'auto') === 'env_keys') {
                $userKey = is_string($b->docker_env_user_key) ? trim($b->docker_env_user_key) : '';
                $passKey = is_string($b->docker_env_password_key) ? trim($b->docker_env_password_key) : '';
                $dbKey = is_string($b->docker_env_db_key) ? trim($b->docker_env_db_key) : '';

                $assign = [];
                if ($userKey !== '') $assign[] = 'DB_USER="$(printenv '.escapeshellarg($userKey).' 2>/dev/null || true)"';
                if ($passKey !== '') $assign[] = 'PGPASSWORD="$(printenv '.escapeshellarg($passKey).' 2>/dev/null || true)"';
                if ($dbKey !== '') $assign[] = 'DB_NAME="$(printenv '.escapeshellarg($dbKey).' 2>/dev/null || true)"';

                $command = trim(implode("\n", array_filter([
                    ...$assign,
                    trim(implode(' ', array_filter([
                        'pg_dump',
                        '--clean',
                        '--if-exists',
                        '--no-owner',
                        '--no-privileges',
                        $this->optionalFlag('-h', $b->db_host),
                        $this->optionalFlag('-p', $b->db_port),
                        $userKey !== '' ? '-U "$DB_USER"' : null,
                        $dbKey !== '' ? '"$DB_NAME"' : $this->shellArg((string) $b->db_name),
                    ]))),
                ])));

                $runner = $this->wrapCommandForExecutionMode($b, $command);

                return <<<BASH
FILE={$this->shellArg("{$file}.sql.gz")}
{$runner} | gzip -9 > "\${FILE}"
BASH;
            }

            $userRaw = is_string($b->db_user) ? trim($b->db_user) : '';
            $useExplicitUser = $userRaw !== '' && strtolower($userRaw) !== 'postgres';
            $userAssignment = $useExplicitUser
                ? 'DB_USER='.$this->shellArg($userRaw)
                : 'DB_USER="${DB_USERNAME:-${POSTGRES_USER:-${POSTGRESQL_USER:-postgres}}}"';
            $passwordAssignment = $b->db_password
                ? 'PGPASSWORD='.$this->shellArg((string) $b->db_password)
                : 'PGPASSWORD="${DB_PASSWORD:-${POSTGRES_PASSWORD:-${POSTGRESQL_PASSWORD:-}}}"';

            $command = trim(implode("\n", array_filter([
                $userAssignment,
                $passwordAssignment,
                trim(implode(' ', array_filter([
                    'pg_dump',
                    '--clean',
                    '--if-exists',
                    '--no-owner',
                    '--no-privileges',
                    $this->optionalFlag('-h', $b->db_host),
                    $this->optionalFlag('-p', $b->db_port),
                    '-U "$DB_USER"',
                    $this->shellArg((string) $b->db_name),
                ]))),
            ])));

            $runner = $this->wrapCommandForExecutionMode($b, $command);

            return <<<BASH
FILE={$this->shellArg("{$file}.sql.gz")}
{$runner} | gzip -9 > "\${FILE}"
BASH;
        }

        $user = $b->db_user ?: 'postgres';
        $command = trim(implode(' ', array_filter([
            $b->db_password ? 'PGPASSWORD='.$this->shellArg((string) $b->db_password) : null,
            'pg_dump',
            '--clean',
            '--if-exists',
            '--no-owner',
            '--no-privileges',
            $this->optionalFlag('-h', $b->db_host),
            $this->optionalFlag('-p', $b->db_port),
            '-U '.$this->shellArg((string) $user),
            $this->shellArg((string) $b->db_name),
        ])));

        $runner = $this->wrapCommandForExecutionMode($b, $command);

        return <<<BASH
FILE={$this->shellArg("{$file}.sql.gz")}
{$runner} | gzip -9 > "\${FILE}"
BASH;
    }

    private function sqliteDump(DatabaseBackup $b, string $file): string
    {
        $runner = $this->wrapCommandForExecutionMode(
            $b,
            'gzip -c '.$this->shellArg((string) $b->db_name)
        );

        return <<<BASH
FILE={$this->shellArg("{$file}.sqlite.gz")}
{$runner} > "\${FILE}"
BASH;
    }

    private function wrapCommandForExecutionMode(DatabaseBackup $backup, string $command): string
    {
        return match ($backup->execution_mode ?: 'direct') {
            'docker_container' => 'docker exec '
                .$this->shellArg((string) $backup->docker_container)
                .' sh -lc '
                .$this->shellArg($command),
            'docker_compose' => $this->dockerComposeExecPrefix($backup)
                .' sh -lc '
                .$this->shellArg($command),
            default => $command,
        };
    }

    private function dockerComposeExecPrefix(DatabaseBackup $backup): string
    {
        $path = trim((string) $backup->docker_compose_path);
        $prefix = 'docker compose';

        if ($path !== '') {
            if (preg_match('/\.ya?ml$/i', $path)) {
                $prefix .= ' -f '.$this->shellArg($path);
            } else {
                $prefix .= ' --project-directory '.$this->shellArg($path);
            }
        }

        return $prefix
            .' exec -T '
            .$this->shellArg((string) $backup->docker_compose_service);
    }

    private function optionalFlag(string $flag, mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $flag.' '.$this->shellArg($value);
    }

    private function shellArg(string $value): string
    {
        return escapeshellarg($value);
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
