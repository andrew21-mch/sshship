<?php

namespace App\Services;

use App\Models\Server;

class ServerResetService
{
    public function __construct(
        private readonly ServerService $servers,
    ) {}

    /**
     * @return array{ok: bool, output?: string, message?: string}
     */
    public function run(Server $server, string $action): array
    {
        $actions = config('server_reset.actions', []);
        if (! is_array($actions) || ! isset($actions[$action]) || ! is_array($actions[$action])) {
            return ['ok' => false, 'output' => '', 'message' => 'Unknown action.'];
        }

        $def = $actions[$action];
        $script = $def['script'] ?? '';
        if (! is_string($script) || trim($script) === '') {
            return ['ok' => false, 'output' => '', 'message' => 'Invalid reset action definition.'];
        }

        $timeout = (int) ($def['timeout'] ?? 60);

        return $this->servers->execScript($server, $script, max(15, min(300, $timeout)));
    }

    /**
     * @return list<array{key: string, label: string, description: string, requires_confirmation: bool}>
     */
    public function actionSummaries(): array
    {
        $actions = config('server_reset.actions', []);
        if (! is_array($actions)) {
            return [];
        }

        $out = [];
        foreach ($actions as $key => $def) {
            if (! is_string($key) || ! is_array($def)) {
                continue;
            }
            $out[] = [
                'key'                   => $key,
                'label'                 => is_string($def['label'] ?? null) ? $def['label'] : $key,
                'description'           => is_string($def['description'] ?? null) ? trim($def['description']) : '',
                'requires_confirmation' => (bool) ($def['requires_confirmation'] ?? true),
            ];
        }

        return $out;
    }

    public function requiresConfirmation(string $action): bool
    {
        $def = config('server_reset.actions.'.$action);

        return is_array($def) && (bool) ($def['requires_confirmation'] ?? true);
    }
}
