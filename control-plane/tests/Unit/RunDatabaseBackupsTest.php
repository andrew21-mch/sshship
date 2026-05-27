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
        $this->assertStringContainsString("DB_USER=", $script);
        $this->assertStringContainsString("myapp", $script);
        $this->assertStringContainsString("PGPASSWORD=", $script);
        $this->assertStringContainsString("secret", $script);
        $this->assertStringContainsString('pg_dump --clean --if-exists --no-owner --no-privileges', $script);
        $this->assertStringContainsString('-U "$DB_USER"', $script);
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

        $this->assertStringContainsString('POSTGRES_USER', $script);
        $this->assertStringContainsString('-U "$DB_USER"', $script);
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

        $this->assertStringContainsString('DB_USERNAME', $script);
        $this->assertStringContainsString('POSTGRES_USER', $script);
        $this->assertStringContainsString('-U "$DB_USER"', $script);
    }

    public function test_builds_docker_postgres_script_with_explicit_env_keys(): void
    {
        $script = $this->buildScriptFor(new DatabaseBackup([
            'storage_path' => '/var/backups/stackpilot',
            'db_type' => 'postgres',
            'db_name' => '',
            'db_user' => null,
            'db_password' => null,
            'execution_mode' => 'docker_container',
            'docker_container' => 'sshship-postgres',
            'docker_env_mode' => 'env_keys',
            'docker_env_user_key' => 'PGUSER',
            'docker_env_password_key' => 'PGPASSWORD',
            'docker_env_db_key' => 'PGDATABASE',
            'storage_type' => 'server',
        ]));

        $this->assertStringContainsString('printenv', $script);
        $this->assertStringContainsString('PGUSER', $script);
        $this->assertStringContainsString('PGPASSWORD', $script);
        $this->assertStringContainsString('PGDATABASE', $script);
        $this->assertStringContainsString('"$DB_NAME"', $script);
        $this->assertStringContainsString('pg_dump --clean --if-exists --no-owner --no-privileges', $script);
    }

    private function buildScriptFor(DatabaseBackup $backup): string
    {
        $command = new RunDatabaseBackups;
        $method = new ReflectionMethod($command, 'buildScript');
        $method->setAccessible(true);

        return (string) $method->invoke($command, $backup);
    }
}
