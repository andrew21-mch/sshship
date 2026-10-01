<?php

namespace App\Services\Uptime;

use App\Models\Server;
use App\Models\UptimeCheck;
use App\Models\User;
use App\Rules\PublicEndpoint;
use App\Services\TeamAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Shared validate + persist for Blade and Observatory API uptime CRUD.
 */
final class UptimeCheckWriter
{
    /**
     * @return array<string, mixed>
     */
    public function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:128'],
            'type' => ['required', 'in:http,tcp,heartbeat'],
            'server_id' => ['nullable', 'integer'],
            'url' => ['nullable', 'string', 'max:2000', new PublicEndpoint()],
            'expected_status' => ['nullable', 'integer', 'min:100', 'max:599'],
            'keyword' => ['nullable', 'string', 'max:255'],
            'keyword_mode' => ['nullable', 'string', Rule::in(['contains', 'absent'])],
            'check_ssl' => ['nullable', 'boolean'],
            'ssl_warn_days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'heartbeat_grace_seconds' => ['nullable', 'integer', 'min:30', 'max:86400'],
            'vantage' => ['nullable', 'string', Rule::in(['auto', 'control_plane', 'server', 'dual'])],
            'host' => ['nullable', 'string', 'max:255', new PublicEndpoint()],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'interval_seconds' => ['nullable', 'integer', 'min:30', 'max:3600'],
            'timeout_seconds' => ['nullable', 'integer', 'min:2', 'max:60'],
            'failure_threshold' => ['nullable', 'integer', 'min:1', 'max:20'],
            'recovery_threshold' => ['nullable', 'integer', 'min:1', 'max:20'],
            'enabled' => ['nullable', 'boolean'],
        ]);

        $data['enabled'] = $request->boolean('enabled', true);
        $data['check_ssl'] = $request->boolean('check_ssl', false);

        return $data;
    }

    public function resolveServer(TeamAccess $access, array $data): ?Server
    {
        $serverId = (int) ($data['server_id'] ?? 0);
        if (! $serverId) {
            return null;
        }

        return $access->serversQuery()->where('id', $serverId)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function assertTargetRules(array $data, ?Server $server): void
    {
        if ($data['type'] === UptimeCheck::TYPE_HEARTBEAT) {
            return;
        }

        if ($data['type'] === UptimeCheck::TYPE_HTTP) {
            if (empty($data['url'])) {
                throw ValidationException::withMessages(['url' => 'URL is required for HTTP checks.']);
            }

            if (($data['vantage'] ?? 'auto') === 'dual' && ! $server) {
                throw ValidationException::withMessages(['vantage' => 'Dual vantage requires an attached server.']);
            }

            if (($data['vantage'] ?? '') === 'server' && ! $server) {
                throw ValidationException::withMessages(['server_id' => 'Server vantage requires an attached server.']);
            }

            return;
        }

        if (empty($data['host']) || empty($data['port'])) {
            throw ValidationException::withMessages(['host' => 'Host and port are required for TCP checks.']);
        }

        if (! $server && ! in_array((int) $data['port'], [80, 443], true)) {
            throw ValidationException::withMessages([
                'port' => 'For safety, TCP checks must use port 80 or 443 unless attached to a server.',
            ]);
        }

        if ($server) {
            if (trim((string) $data['host']) !== trim((string) $server->host)
                || (int) $data['port'] !== (int) $server->port) {
                throw ValidationException::withMessages([
                    'host' => 'Host/port must match the selected server.',
                ]);
            }
        }

        if (($data['vantage'] ?? 'auto') === 'dual' && ! $server) {
            throw ValidationException::withMessages(['vantage' => 'Dual vantage requires an attached server.']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function payload(User $user, array $data, ?Server $server, ?UptimeCheck $existing = null): array
    {
        $type = $data['type'];
        $base = [
            'user_id' => $user->id,
            'team_id' => $user->current_team_id,
            'server_id' => $type === UptimeCheck::TYPE_HEARTBEAT ? null : $server?->id,
            'name' => $data['name'],
            'enabled' => (bool) ($data['enabled'] ?? true),
            'type' => $type,
            'url' => $type === UptimeCheck::TYPE_HTTP ? $data['url'] : null,
            'expected_status' => $type === UptimeCheck::TYPE_HTTP ? ($data['expected_status'] ?? 200) : null,
            'keyword' => $type === UptimeCheck::TYPE_HTTP ? ($data['keyword'] ?? null) : null,
            'keyword_mode' => $type === UptimeCheck::TYPE_HTTP ? ($data['keyword_mode'] ?? 'contains') : 'contains',
            'check_ssl' => $type === UptimeCheck::TYPE_HTTP ? (bool) ($data['check_ssl'] ?? false) : false,
            'ssl_warn_days' => $type === UptimeCheck::TYPE_HTTP ? (int) ($data['ssl_warn_days'] ?? 14) : 14,
            'vantage' => $type === UptimeCheck::TYPE_HEARTBEAT ? 'auto' : ($data['vantage'] ?? 'auto'),
            'host' => $type === UptimeCheck::TYPE_TCP ? $data['host'] : null,
            'port' => $type === UptimeCheck::TYPE_TCP ? $data['port'] : null,
            'interval_seconds' => (int) ($data['interval_seconds'] ?? 60),
            'timeout_seconds' => (int) ($data['timeout_seconds'] ?? 10),
            'failure_threshold' => (int) ($data['failure_threshold'] ?? 3),
            'recovery_threshold' => (int) ($data['recovery_threshold'] ?? 1),
            'heartbeat_grace_seconds' => $type === UptimeCheck::TYPE_HEARTBEAT
                ? (int) ($data['heartbeat_grace_seconds'] ?? 120)
                : null,
        ];

        if ($type === UptimeCheck::TYPE_HEARTBEAT) {
            $base['heartbeat_token'] = $existing?->heartbeat_token ?: UptimeCheck::mintHeartbeatToken();
        } else {
            $base['heartbeat_token'] = null;
            $base['last_heartbeat_at'] = null;
        }

        return $base;
    }

    public function create(Request $request, TeamAccess $access): UptimeCheck
    {
        $data = $this->validated($request);
        $server = $this->resolveServer($access, $data);
        $this->assertTargetRules($data, $server);

        return UptimeCheck::query()->create($this->payload($request->user(), $data, $server));
    }

    public function update(Request $request, TeamAccess $access, UptimeCheck $check): UptimeCheck
    {
        $data = $this->validated($request);
        $server = $this->resolveServer($access, $data);
        $this->assertTargetRules($data, $server);
        $check->update($this->payload($request->user(), $data, $server, $check));

        return $check->fresh();
    }
}
