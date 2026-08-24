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
                // Dumps regularly exceed the default 60s exec timeout and surface as
                // "Operation timed out" from the HTTP client. Allow up to 30 minutes.
                $result = $serverService->execScript($server, $script, 1800);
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

        $keepCount = max(0, (int) ($backup->keep_count ?? 5));
        $prune = $this->buildPruneScript($path, $safeName, $keepCount);

        return <<<BASH
set -euo pipefail
mkdir -p {$this->shellArg($path)}
{$dump}
echo "FILE=\${FILE}"
SIZE=\$(stat -c%s "\${FILE}" 2>/dev/null || echo 0)
echo "SIZE=\${SIZE}"
{$s3Upload}
{$prune}
BASH;
    }

    /**
     * Keep only the newest N matching dump files. keep_count=0 means keep forever.
     */
    private function buildPruneScript(string $path, string $safeName, int $keepCount): string
    {
        if ($keepCount <= 0) {
            return '# Retention disabled (keep_count=0) — not pruning old backups';
        }

        $dir = $this->shellArg($path);
        $keep = (int) $keepCount;

        // Keep newest N by mtime; delete the rest. Failures must not fail the backup.
        return <<<BASH
# Rotate: keep only the newest {$keep} backup file(s) for this database
KEEP={$keep}
PRUNE_LIST=\$(ls -1t {$dir}/{$safeName}_*.gz 2>/dev/null | tail -n +"\$((KEEP + 1))" || true)
if [ -n "\$PRUNE_LIST" ]; then
  PRUNED=0
  while IFS= read -r _old_backup; do
    [ -n "\$_old_backup" ] || continue
    rm -f -- "\$_old_backup" 2>/dev/null || true
    PRUNED=\$((PRUNED + 1))
  done <<EOF
\$PRUNE_LIST
EOF
  echo "PRUNED=\${PRUNED}"
fi
BASH;
    }

    private function mysqlDump(DatabaseBackup $b, string $file): string
    {
        $host = $this->isDockerExecution($b) ? $this->effectiveDbHostForDocker($b->db_host) : $b->db_host;

        if ($this->isDockerExecution($b)) {
            return <<<BASH
FILE={$this->shellArg("{$file}.sql.gz")}
{$this->buildDockerMysqlCommand($b, $host)} | gzip -9 > "\${FILE}"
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
            $this->optionalFlag('-h', $host),
            $this->optionalFlag('-P', $b->db_port),
            $b->db_user ? '-u '.$this->shellArg((string) $b->db_user) : null,
            $this->shellArg((string) $b->db_name),
        ])));

        return <<<BASH
FILE={$this->shellArg("{$file}.sql.gz")}
{$command} | gzip -9 > "\${FILE}"
BASH;
    }

    private function postgresDump(DatabaseBackup $b, string $file): string
    {
        $host = $this->isDockerExecution($b) ? $this->effectiveDbHostForDocker($b->db_host) : $b->db_host;

        if ($this->isDockerExecution($b)) {
            return <<<BASH
FILE={$this->shellArg("{$file}.sql.gz")}
{$this->buildDockerPostgresCommand($b, $host)} | gzip -9 > "\${FILE}"
BASH;
        }

        $command = trim(implode(' ', array_filter([
            $b->db_password ? 'PGPASSWORD='.$this->shellArg((string) $b->db_password) : null,
            'pg_dump',
            '--clean',
            '--if-exists',
            '--no-owner',
            '--no-privileges',
            $this->optionalFlag('-h', $host),
            $this->optionalFlag('-p', $b->db_port),
            '-U '.$this->shellArg((string) ($b->db_user ?: 'postgres')),
            $this->shellArg((string) $b->db_name),
        ])));

        return <<<BASH
FILE={$this->shellArg("{$file}.sql.gz")}
{$command} | gzip -9 > "\${FILE}"
BASH;
    }

    private function isDockerExecution(DatabaseBackup $backup): bool
    {
        return in_array($backup->execution_mode ?: 'direct', ['docker_container', 'docker_compose'], true);
    }

    private function effectiveDbHostForDocker(mixed $host): ?string
    {
        $host = is_string($host) ? trim($host) : '';
        if ($host === '') {
            return null;
        }

        $ignored = [
            '127.0.0.1', 'localhost', '::1',
            'postgres', 'postgresql', 'pgsql',
            'mysql', 'mariadb', 'db', 'database',
        ];

        return in_array(strtolower($host), $ignored, true) ? null : $host;
    }

    private function buildDockerPostgresCommand(DatabaseBackup $backup, ?string $host): string
    {
        return $this->buildDockerDatabaseCommand($backup, $host, 'postgres');
    }

    private function buildDockerMysqlCommand(DatabaseBackup $backup, ?string $host): string
    {
        return $this->buildDockerDatabaseCommand($backup, $host, 'mysql');
    }

    private function buildDockerDatabaseCommand(DatabaseBackup $backup, ?string $host, string $engine): string
    {
        $user = is_string($backup->db_user) ? trim($backup->db_user) : '';
        $password = is_string($backup->db_password) ? $backup->db_password : '';
        $dbName = is_string($backup->db_name) ? trim($backup->db_name) : '';

        if ($user !== '' && $dbName !== '') {
            return $this->wrapCommandForExecutionMode(
                $backup,
                $this->buildLiteralDockerDumpCommand($backup, $host, $engine, $user, $password, $dbName)
            );
        }

        return $this->buildDockerDatabaseCommandFromContainerEnv($backup, $host, $engine);
    }

    private function buildLiteralDockerDumpCommand(
        DatabaseBackup $backup,
        ?string $host,
        string $engine,
        string $user,
        string $password,
        string $dbName
    ): string {
        $lines = [];

        if ($engine === 'postgres') {
            if ($password !== '') {
                $lines[] = 'PGPASSWORD='.$this->shellArg($password);
            }

            $lines[] = trim(implode(' ', array_filter([
                'pg_dump',
                '--clean',
                '--if-exists',
                '--no-owner',
                '--no-privileges',
                $this->optionalFlag('-h', $host),
                $this->optionalFlag('-p', $backup->db_port),
                '-U '.$this->shellArg($user),
                $this->shellArg($dbName),
            ])));
        } else {
            if ($password !== '') {
                $lines[] = 'MYSQL_PWD='.$this->shellArg($password);
            }

            $lines[] = trim(implode(' ', array_filter([
                'mysqldump',
                '--single-transaction',
                '--quick',
                '--routines',
                '--triggers',
                '--hex-blob',
                $this->optionalFlag('-h', $host),
                $this->optionalFlag('-P', $backup->db_port),
                '-u '.$this->shellArg($user),
                $this->shellArg($dbName),
            ])));
        }

        return trim(implode("\n", $lines));
    }

    private function buildDockerDatabaseCommandFromContainerEnv(DatabaseBackup $backup, ?string $host, string $engine): string
    {
        $useEnvKeys = ($backup->docker_env_mode ?? 'auto') === 'env_keys';
        $userKey = $useEnvKeys ? trim((string) ($backup->docker_env_user_key ?? '')) : '';
        $passKey = $useEnvKeys ? trim((string) ($backup->docker_env_password_key ?? '')) : '';
        $dbKey = $useEnvKeys ? trim((string) ($backup->docker_env_db_key ?? '')) : '';
        $envFile = $this->resolveDockerEnvFilePath($backup);
        $dbName = is_string($backup->db_name) ? trim($backup->db_name) : '';

        $passwordVar = $engine === 'postgres' ? 'PGPASSWORD' : 'MYSQL_PWD';
        $hostPrefix = $envFile !== null ? [$this->readDotenvHelperDefinition()] : [];
        $innerLines = [];

        if ($envFile !== null) {
            $hostPrefix[] = $this->dockerCredentialAssignment('DB_USER', '', $userKey, $envFile, '');
            $hostPrefix[] = $this->dockerCredentialAssignment($passwordVar, '', $passKey, $envFile, '');
            if ($dbName === '' && $dbKey !== '') {
                $hostPrefix[] = $this->dockerCredentialAssignment('DB_NAME', '', $dbKey, $envFile, '');
            }

            $dbTarget = $dbName !== '' ? $this->shellArg($dbName) : ($dbKey !== '' ? '"$DB_NAME"' : $this->shellArg(''));

            if ($engine === 'postgres') {
                $innerLines[] = trim(implode(' ', array_filter([
                    'pg_dump', '--clean', '--if-exists', '--no-owner', '--no-privileges',
                    $this->optionalFlag('-h', $host), $this->optionalFlag('-p', $backup->db_port),
                    '-U "$DB_USER"', $dbTarget,
                ])));
            } else {
                $innerLines[] = trim(implode(' ', array_filter([
                    'mysqldump', '--single-transaction', '--quick', '--routines', '--triggers', '--hex-blob',
                    $this->optionalFlag('-h', $host), $this->optionalFlag('-P', $backup->db_port),
                    '-u "$DB_USER"', $dbTarget,
                ])));
            }

            $passEnv = ['DB_USER', $passwordVar];
            if ($dbName === '' && $dbKey !== '') {
                $passEnv[] = 'DB_NAME';
            }

            $runner = $this->wrapCommandForExecutionMode($backup, trim(implode("\n", $innerLines)), $passEnv);

            return trim(implode("\n", [...$hostPrefix, $runner]));
        }

        // Resolve credentials inside the container with printenv.
        $innerLines[] = $this->inContainerEnvAssignment('DB_USER', $userKey, ['DB_USERNAME', 'POSTGRES_USER', 'POSTGRESQL_USER', 'MYSQL_USER', 'MARIADB_USER']);
        $innerLines[] = $this->inContainerEnvAssignment($passwordVar, $passKey, ['DB_PASSWORD', 'POSTGRES_PASSWORD', 'POSTGRESQL_PASSWORD', 'MYSQL_PASSWORD', 'MYSQL_ROOT_PASSWORD', 'MARIADB_PASSWORD']);
        if ($dbName === '') {
            $innerLines[] = $this->inContainerEnvAssignment('DB_NAME', $dbKey, ['DB_DATABASE', 'POSTGRES_DB', 'POSTGRES_DATABASE', 'MYSQL_DATABASE', 'MARIADB_DATABASE']);
        }

        $dbTarget = $dbName !== '' ? $this->shellArg($dbName) : '"$DB_NAME"';

        if ($engine === 'postgres') {
            $innerLines[] = trim(implode(' ', array_filter([
                'pg_dump', '--clean', '--if-exists', '--no-owner', '--no-privileges',
                $this->optionalFlag('-h', $host), $this->optionalFlag('-p', $backup->db_port),
                '-U "$DB_USER"', $dbTarget,
            ])));
        } else {
            $innerLines[] = trim(implode(' ', array_filter([
                'mysqldump', '--single-transaction', '--quick', '--routines', '--triggers', '--hex-blob',
                $this->optionalFlag('-h', $host), $this->optionalFlag('-P', $backup->db_port),
                '-u "$DB_USER"', $dbTarget,
            ])));
        }

        return $this->wrapCommandForExecutionMode($backup, trim(implode("\n", $innerLines)));
    }

    /** @param  list<string>  $fallbackKeys */
    private function inContainerEnvAssignment(string $variable, string $preferredKey, array $fallbackKeys): string
    {
        if ($preferredKey !== '') {
            return $variable.'="$(printenv '.$this->shellArg($preferredKey).' 2>/dev/null || true)"';
        }

        $parts = array_map(
            fn (string $key): string => 'printenv '.$this->shellArg($key).' 2>/dev/null',
            $fallbackKeys
        );

        return $variable.'="$('.implode(' || ', $parts).' || true)"';
    }

    private function resolveDockerEnvFilePath(DatabaseBackup $backup): ?string
    {
        $path = trim((string) $backup->docker_compose_path);
        if ($path === '') {
            return null;
        }

        if (preg_match('/\.env$/i', $path)) {
            return $path;
        }

        if (preg_match('/\.ya?ml$/i', $path)) {
            return dirname($path).'/.env';
        }

        return rtrim($path, '/').'/.env';
    }

    private function readDotenvHelperDefinition(): string
    {
        return <<<'BASH'
read_dotenv_key() {
  local file="$1"
  local key="$2"
  [ -f "$file" ] || return 0
  local line val
  line="$(grep -E "^${key}=" "$file" 2>/dev/null | tail -1 || true)"
  [ -n "$line" ] || return 0
  val="${line#*=}"
  val="${val%\"}"; val="${val#\"}"
  val="${val%\'}"; val="${val#\'}"
  printf '%s' "$val"
}
BASH;
    }

    private function dockerCredentialAssignment(
        string $variable,
        string $savedValue,
        string $envKey,
        ?string $envFile,
        string $containerFallback
    ): string {
        if ($savedValue !== '') {
            return $variable.'='.$this->shellArg($savedValue);
        }

        if ($envKey !== '' && $envFile !== null) {
            return $variable.'="$(read_dotenv_key '.$this->shellArg($envFile).' '.$this->shellArg($envKey).')"';
        }

        if ($envKey !== '') {
            return $variable.'="$(printenv '.$this->shellArg($envKey).' 2>/dev/null || true)"';
        }

        return $containerFallback === ''
            ? $variable.'=""'
            : $variable.'="'.$containerFallback.'"';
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

    private function wrapCommandForExecutionMode(DatabaseBackup $backup, string $command, array $passEnv = []): string
    {
        $envFlags = '';
        foreach ($passEnv as $variable) {
            $variable = trim($variable);
            if ($variable !== '') {
                $envFlags .= ' -e '.$variable;
            }
        }

        return match ($backup->execution_mode ?: 'direct') {
            'docker_container' => 'docker exec'.$envFlags.' '
                .$this->shellArg((string) $backup->docker_container)
                .' sh -lc '
                .$this->shellArg($command),
            'docker_compose' => $this->dockerComposeExecPrefix($backup).$envFlags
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
