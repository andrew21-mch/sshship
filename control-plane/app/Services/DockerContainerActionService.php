<?php

namespace App\Services;

use App\Models\Server;

/**
 * Allowlisted Docker lifecycle actions via SSH (restart / start / stop / rm).
 * No kill/exec/arbitrary flags beyond force-remove for delete.
 */
class DockerContainerActionService
{
    public const ACTIONS = ['restart', 'start', 'stop', 'rm'];

    public function __construct(
        private readonly ServerService $servers,
    ) {}

    /**
     * @return array{ok: bool, output?: string, message?: string, action?: string, container?: string}
     */
    public function run(Server $server, string $action, string $container): array
    {
        $action = strtolower(trim($action));
        if (! in_array($action, self::ACTIONS, true)) {
            return ['ok' => false, 'message' => 'Unsupported Docker action.'];
        }

        $container = trim($container);
        if ($container === '' || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,199}$/', $container)) {
            return ['ok' => false, 'message' => 'Invalid container name.'];
        }

        $name = escapeshellarg($container);
        // Delete: force-remove so a running container can be deleted after typed confirmation.
        // Does not remove volumes or images.
        $dockerCmd = $action === 'rm' ? "docker rm -f {$name}" : "docker {$action} {$name}";

        $script = <<<BASH
set -euo pipefail
if ! command -v docker >/dev/null 2>&1; then
  echo "Docker is not installed on this server."
  exit 2
fi
{$dockerCmd}
BASH;

        $result = $this->servers->execScript($server, $script, 90);

        return [
            'ok' => (bool) ($result['ok'] ?? false),
            'output' => (string) ($result['output'] ?? ''),
            'message' => $result['message'] ?? null,
            'action' => $action,
            'container' => $container,
        ];
    }
}
