<?php

namespace App\Services;

use App\Models\Server;
use App\Models\User;
use App\Services\Executor\ExecutorClient;

class ServerService
{
    public function __construct(
        private readonly ExecutorClient $executor,
    ) {}

    public function create(User $user, array $data): Server
    {
        $knownHosts = null;
        if (! empty($data['ssh_known_hosts']) && is_string($data['ssh_known_hosts'])) {
            $t = trim($data['ssh_known_hosts']);
            $knownHosts = $t !== '' ? $t : null;
        }

        return Server::query()->create([
            'user_id' => $user->id,
            'team_id' => $user->current_team_id,
            'name' => $data['name'],
            'host' => $data['host'],
            'port' => $data['port'] ?? 22,
            'ssh_user' => $data['ssh_user'],
            'ssh_private_key' => $data['ssh_private_key'],
            'ssh_known_hosts' => $knownHosts,
        ]);
    }

    public function update(Server $server, array $data): Server
    {
        $server->fill([
            'name' => $data['name'] ?? $server->name,
            'host' => $data['host'] ?? $server->host,
            'port' => $data['port'] ?? $server->port,
            'ssh_user' => $data['ssh_user'] ?? $server->ssh_user,
        ]);
        if (array_key_exists('ssh_private_key', $data) && is_string($data['ssh_private_key']) && $data['ssh_private_key'] !== '') {
            $server->ssh_private_key = $data['ssh_private_key'];
        }
        $server->save();

        return $server;
    }

    /**
     * @return array{ok: bool, message?: string}
     */
    public function testSsh(Server $server): array
    {
        return $this->executor->sshTest($server->executorSshPayload());
    }

    /**
     * @return array{ok: bool, output?: string, message?: string}
     */
    public function execScript(Server $server, string $script, int $timeoutSeconds = 60): array
    {
        return $this->executor->exec($server->executorSshPayload(), $script, $timeoutSeconds);
    }
}
