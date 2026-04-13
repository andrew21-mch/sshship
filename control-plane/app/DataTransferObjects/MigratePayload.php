<?php

namespace App\DataTransferObjects;

use App\Models\Migration;
use App\Models\Server;

final class MigratePayload
{
    public function __construct(
        public string $migrationId,
        public array $sourceSsh,
        public array $targetSsh,
        public array $filesPaths,
        public ?array $db,
    ) {}

    public static function from(Migration $migration, Server $source, Server $target): self
    {
        $sshKnownHostsSource = is_string($source->ssh_known_hosts) && trim($source->ssh_known_hosts) !== ''
            ? trim($source->ssh_known_hosts)
            : null;
        $sshKnownHostsTarget = is_string($target->ssh_known_hosts) && trim($target->ssh_known_hosts) !== ''
            ? trim($target->ssh_known_hosts)
            : null;

        $db = null;
        if (is_string($migration->db_engine) && $migration->db_engine !== '') {
            $db = [
                'engine' => $migration->db_engine,
                'name'   => $migration->db_name,
                'host'   => $migration->db_host,
                'port'   => $migration->db_port,
                'user'   => $migration->db_user,
                'pass'   => $migration->db_password,
                'mongo_uri' => $migration->mongo_uri,
            ];
        }

        return new self(
            migrationId: (string) $migration->id,
            sourceSsh: [
                'host' => $source->host,
                'port' => (int) ($source->port ?: 22),
                'ssh_user' => $source->ssh_user,
                'ssh_private_key' => $source->ssh_private_key,
                'ssh_known_hosts' => $sshKnownHostsSource,
            ],
            targetSsh: [
                'host' => $target->host,
                'port' => (int) ($target->port ?: 22),
                'ssh_user' => $target->ssh_user,
                'ssh_private_key' => $target->ssh_private_key,
                'ssh_known_hosts' => $sshKnownHostsTarget,
            ],
            filesPaths: $migration->migrate_files ? $migration->filesPathsArray() : [],
            db: $db,
        );
    }

    public function toExecutorArray(): array
    {
        return [
            'migration_id' => $this->migrationId,
            'source' => $this->sourceSsh,
            'target' => $this->targetSsh,
            'files_paths' => $this->filesPaths,
            'db' => $this->db,
        ];
    }
}

