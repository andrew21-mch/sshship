<?php

namespace App\Services;

use App\Models\Server;
use App\Models\User;
use App\Services\Executor\ExecutorClient;
use Illuminate\Support\Str;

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

        $groupId = null;
        if (array_key_exists('server_group_id', $data) || array_key_exists('server_group_name', $data)) {
            $groupId = app(ServerGroupService::class)->resolveGroupId($user, $data);
        }

        [$provider, $providerSource] = $this->resolveProvider($data);

        return Server::query()->create([
            'user_id' => $user->id,
            'team_id' => $user->current_team_id,
            'server_group_id' => $groupId,
            'name' => $data['name'],
            'provider' => $provider,
            'provider_source' => $providerSource,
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

        if (array_key_exists('provider', $data)) {
            [$provider, $source] = $this->resolveProvider([
                ...$data,
                'host' => $data['host'] ?? $server->host,
            ]);
            $server->provider = $provider;
            $server->provider_source = $source;
        } elseif (array_key_exists('host', $data) && $server->provider_source !== 'manual') {
            [$provider, $source] = $this->resolveProvider([
                'provider' => null,
                'host' => $data['host'],
            ]);
            $server->provider = $provider;
            $server->provider_source = $source;
        }

        if (array_key_exists('ssh_private_key', $data) && is_string($data['ssh_private_key']) && $data['ssh_private_key'] !== '') {
            $server->ssh_private_key = $data['ssh_private_key'];
        }
        if (array_key_exists('ssh_known_hosts', $data)) {
            $kh = $data['ssh_known_hosts'];
            $server->ssh_known_hosts = is_string($kh) && trim($kh) !== '' ? trim($kh) : null;
        }
        if (array_key_exists('server_group_id', $data) || array_key_exists('server_group_name', $data)) {
            $owner = $server->user ?? User::query()->find($server->user_id);
            if ($owner) {
                $server->server_group_id = app(ServerGroupService::class)->resolveGroupId(
                    $owner,
                    $data,
                    $server->team_id,
                );
            }
        }
        if (array_key_exists('infra_ignore_docker', $data) || array_key_exists('infra_ignore_systemd', $data)) {
            $ignore = is_array($server->infra_health_ignore) ? $server->infra_health_ignore : [];
            if (array_key_exists('infra_ignore_docker', $data)) {
                $ignore['docker'] = self::linesFromText(is_string($data['infra_ignore_docker'] ?? null) ? $data['infra_ignore_docker'] : '');
            }
            if (array_key_exists('infra_ignore_systemd', $data)) {
                $ignore['systemd'] = self::linesFromText(is_string($data['infra_ignore_systemd'] ?? null) ? $data['infra_ignore_systemd'] : '');
            }
            $server->infra_health_ignore = $ignore;
        }
        $server->save();

        return $server;
    }

    /**
     * Fill provider for servers that never had one set (legacy rows).
     * Skips rows where the user manually chose a provider, and rows already scanned.
     */
    public function detectProviderIfMissing(Server $server, bool $tryReverseDns = true): Server
    {
        if ($server->provider_source === 'manual') {
            return $server;
        }

        // Already scanned (whether we found a provider or not).
        if ($server->provider_source === 'detected') {
            return $server;
        }

        if (filled($server->provider)) {
            return $server;
        }

        $detected = app(ServerProviderDetector::class)->detect((string) $server->host, $tryReverseDns);

        $server->forceFill([
            'provider' => $detected['provider'] ?? null,
            'provider_source' => 'detected',
        ])->save();

        return $server;
    }

    /**
     * @return array{updated: int, skipped: int, unknown: int}
     */
    public function backfillProviders(bool $tryReverseDns = true, ?int $limit = null): array
    {
        $updated = 0;
        $skipped = 0;
        $unknown = 0;

        $query = Server::query()
            ->where(function ($q) {
                $q->whereNull('provider')
                    ->orWhere(function ($q2) {
                        $q2->whereNull('provider_source')->whereNotNull('provider');
                    });
            })
            ->where(function ($q) {
                $q->whereNull('provider_source')->orWhere('provider_source', '!=', 'manual');
            })
            ->orderBy('id');

        if ($limit) {
            $query->limit($limit);
        }

        foreach ($query->cursor() as $server) {
            if ($server->provider_source === 'manual') {
                $skipped++;

                continue;
            }

            $before = $server->provider;
            $this->detectProviderIfMissing($server, $tryReverseDns);
            $server->refresh();

            if ($server->provider && $server->provider !== $before) {
                $updated++;
            } elseif (! $server->provider) {
                $unknown++;
            } else {
                $skipped++;
            }
        }

        return compact('updated', 'skipped', 'unknown');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: ?string, 1: ?string}
     */
    private function resolveProvider(array $data): array
    {
        $raw = isset($data['provider']) ? trim((string) $data['provider']) : '';
        if ($raw === '' || strtolower($raw) === 'auto' || strtolower($raw) === 'unknown') {
            $detected = app(ServerProviderDetector::class)->detect((string) ($data['host'] ?? ''));
            if ($detected) {
                return [$detected['provider'], 'detected'];
            }

            return [null, null];
        }

        $normalized = strtolower($raw);
        if (in_array($normalized, ServerProviderDetector::KNOWN, true)) {
            return [$normalized, 'manual'];
        }

        return [Str::limit($raw, 64, ''), 'manual'];
    }

    /**
     * @return list<string>
     */
    private static function linesFromText(string $text): array
    {
        $lines = preg_split("/\r\n|\r|\n/", $text) ?: [];
        $out = [];
        foreach ($lines as $line) {
            $t = trim((string) $line);
            if ($t !== '') {
                $out[] = $t;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @return array{ok: bool, message?: string}
     */
    public function testSsh(Server $server): array
    {
        $result = $this->executor->sshTest($server->executorSshPayload());
        if (($result['ok'] ?? false) === true) {
            $server->pinObservedHostKey($result['host_key'] ?? null);
        }

        return $result;
    }

    /**
     * @return array{ok: bool, output?: string, message?: string}
     */
    public function execScript(Server $server, string $script, int $timeoutSeconds = 60): array
    {
        return $this->executor->exec($server->executorSshPayload(), $script, $timeoutSeconds);
    }
}
