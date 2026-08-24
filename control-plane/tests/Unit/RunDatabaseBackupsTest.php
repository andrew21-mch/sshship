<?php

namespace Tests\Unit;

use App\Console\Commands\RunDatabaseBackups;
use App\Models\DatabaseBackup;
use ReflectionMethod;
use Tests\TestCase;

class RunDatabaseBackupsTest extends TestCase
{
    public function test_builds_direct_postgres_backup_script_with_hardening_flags(): void
    {
        $script = $this->buildScriptFor(new DatabaseBackup([
            'storage_path' => '/var/backups/stackpilot',
            'db_type' => 'postgres',
            'db_name' => 'stackpilot',
            'db_user' => 'stackpilot',
            'db_password' => 'secret',
            'db_host' => '127.0.0.1',
            'db_port' => '5432',
            'execution_mode' => 'direct',
            'storage_type' => 'server',
        ]));

        $this->assertStringContainsString('pg_dump --clean --if-exists --no-owner --no-privileges', $script);
        $this->assertStringContainsString("-h '127.0.0.1'", $script);
        $this->assertStringContainsString("-p '5432'", $script);
        $this->assertStringContainsString("-U 'stackpilot'", $script);
        $this->assertStringContainsString("| gzip -9 >", $script);
    }

    public function test_builds_docker_container_postgres_backup_script(): void
    {
        $script = $this->buildScriptFor(new DatabaseBackup([
            'storage_path' => '/var/backups/stackpilot',
            'db_type' => 'postgres',
            'db_name' => 'stackpilot',
            'db_user' => 'myapp',
            'db_password' => 'secret',
            'execution_mode' => 'docker_container',
            'docker_container' => 'sshship-postgres',
            'storage_type' => 'server',
        ]));

        $this->assertStringContainsString("docker exec 'sshship-postgres' sh -lc", $script);
        $this->assertStringContainsString('PGPASSWORD=', $script);
        $this->assertStringContainsString('secret', $script);
        $this->assertStringContainsString('myapp', $script);
        $this->assertStringContainsString('stackpilot', $script);
        $this->assertStringContainsString('pg_dump --clean --if-exists --no-owner --no-privileges', $script);
        $this->assertStringNotContainsString('-e DB_USER', $script);
        $this->assertStringNotContainsString('-U "$DB_USER"', $script);
        $this->assertStringNotContainsString("-h '127.0.0.1'", $script);
    }

    public function test_builds_docker_container_postgres_backup_with_container_env_fallback(): void
    {
        $script = $this->buildScriptFor(new DatabaseBackup([
            'storage_path' => '/var/backups/stackpilot',
            'db_type' => 'postgres',
            'db_name' => 'stackpilot',
            'db_user' => null,
            'db_password' => null,
            'execution_mode' => 'docker_container',
            'docker_container' => 'sshship-postgres',
            'storage_type' => 'server',
        ]));

        $this->assertStringContainsString('printenv', $script);
        $this->assertStringContainsString('POSTGRES_USER', $script);
        $this->assertStringContainsString('-U "$DB_USER"', $script);
        $this->assertStringNotContainsString('-e DB_USER', $script);
    }

    public function test_builds_docker_compose_postgres_backup_script(): void
    {
        $script = $this->buildScriptFor(new DatabaseBackup([
            'storage_path' => '/var/backups/stackpilot',
            'db_type' => 'postgres',
            'db_name' => 'stackpilot',
            'db_user' => 'postgres',
            'db_password' => 'secret',
            'execution_mode' => 'docker_compose',
            'docker_compose_service' => 'postgres',
            'docker_compose_path' => '/opt/sshship/docker-compose.yml',
            'storage_type' => 'server',
        ]));

        $this->assertStringContainsString("docker compose -f '/opt/sshship/docker-compose.yml' exec -T 'postgres' sh -lc", $script);
        $this->assertStringContainsString('PGPASSWORD=', $script);
        $this->assertStringContainsString('secret', $script);
        $this->assertStringContainsString('postgres', $script);
        $this->assertStringContainsString('pg_dump --clean --if-exists --no-owner --no-privileges', $script);
    }

    public function test_builds_docker_postgres_script_with_container_env_user_fallback(): void
    {
        $script = $this->buildScriptFor(new DatabaseBackup([
            'storage_path' => '/var/backups/stackpilot',
            'db_type' => 'postgres',
            'db_name' => 'stackpilot',
            'db_user' => null,
            'db_password' => null,
            'execution_mode' => 'docker_container',
            'docker_container' => 'sshship-postgres',
            'storage_type' => 'server',
        ]));

        $this->assertStringContainsString('printenv', $script);
        $this->assertStringContainsString('DB_USERNAME', $script);
        $this->assertStringContainsString('POSTGRES_USER', $script);
        $this->assertStringContainsString('-U "$DB_USER"', $script);
        $this->assertStringNotContainsString('-e DB_USER', $script);
    }

    public function test_builds_docker_postgres_script_with_explicit_env_keys_from_host_env_file(): void
    {
        $script = $this->buildScriptFor(new DatabaseBackup([
            'storage_path' => '/var/backups/stackpilot',
            'db_type' => 'postgres',
            'db_name' => '',
            'db_user' => null,
            'db_password' => null,
            'execution_mode' => 'docker_container',
            'docker_container' => 'sshship-postgres',
            'docker_compose_path' => '/var/www/myapp',
            'docker_env_mode' => 'env_keys',
            'docker_env_user_key' => 'DB_USERNAME',
            'docker_env_password_key' => 'DB_PASSWORD',
            'docker_env_db_key' => 'DB_DATABASE',
            'storage_type' => 'server',
        ]));

        $this->assertStringContainsString('read_dotenv_key', $script);
        $this->assertStringContainsString('/var/www/myapp/.env', $script);
        $this->assertStringContainsString('DB_USERNAME', $script);
        $this->assertStringContainsString('DB_PASSWORD', $script);
        $this->assertStringContainsString('DB_DATABASE', $script);
        $this->assertStringContainsString("docker exec -e DB_USER -e PGPASSWORD -e DB_NAME 'sshship-postgres' sh -lc", $script);
        $this->assertStringContainsString('pg_dump --clean --if-exists --no-owner --no-privileges', $script);
    }


    public function test_backup_script_prunes_to_keep_count(): void
    {
        $script = $this->buildScriptFor(new DatabaseBackup([
            'storage_path' => '/var/backups/stackpilot',
            'db_type' => 'postgres',
            'db_name' => 'stackpilot',
            'db_user' => 'stackpilot',
            'db_password' => 'secret',
            'db_host' => '127.0.0.1',
            'db_port' => '5432',
            'execution_mode' => 'direct',
            'storage_type' => 'server',
            'keep_count' => 5,
        ]));

        $this->assertStringContainsString('KEEP=5', $script);
        $this->assertStringContainsString('stackpilot_*.gz', $script);
        $this->assertStringContainsString('PRUNED=', $script);
        $this->assertStringNotContainsString('mtime +30', $script);
    }

    public function test_backup_script_skips_prune_when_keep_count_is_zero(): void
    {
        $script = $this->buildScriptFor(new DatabaseBackup([
            'storage_path' => '/var/backups/stackpilot',
            'db_type' => 'postgres',
            'db_name' => 'stackpilot',
            'db_user' => 'stackpilot',
            'db_password' => 'secret',
            'db_host' => '127.0.0.1',
            'db_port' => '5432',
            'execution_mode' => 'direct',
            'storage_type' => 'server',
            'keep_count' => 0,
        ]));

        $this->assertStringContainsString('keep_count=0', $script);
        $this->assertStringNotContainsString('KEEP=5', $script);
        $this->assertStringNotContainsString('PRUNED=', $script);
    }

    private function buildScriptFor(DatabaseBackup $backup): string
    {
        $command = new RunDatabaseBackups;
        $method = new ReflectionMethod($command, 'buildScript');
        $method->setAccessible(true);

        return (string) $method->invoke($command, $backup);
    }
}
