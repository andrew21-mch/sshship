<?php

namespace App\Services;

use App\Models\Server;

class ServerQuickCommandService
{
    public function __construct(
        private readonly ServerService $servers,
    ) {}

    /**
     * @return array{ok: bool, output?: string, message?: string}
     */
    public function run(Server $server, string $action): array
    {
        $actions = config('server_quick_commands.actions', []);
        if (! is_array($actions) || ! isset($actions[$action]) || ! is_array($actions[$action])) {
            return ['ok' => false, 'output' => '', 'message' => 'Unknown action.'];
        }

        $def = $actions[$action];
        $script = $def['script'] ?? '';
        if (! is_string($script) || trim($script) === '') {
            return ['ok' => false, 'output' => '', 'message' => 'Invalid command definition.'];
        }

        $timeout = (int) ($def['timeout'] ?? 60);

        return $this->servers->execScript($server, $script, max(10, min(300, $timeout)));
    }

    /** @return list<array{key: string, label: string, description: string, tooltip: string}> */
    public function actionSummaries(): array
    {
        $actions = config('server_quick_commands.actions', []);
        if (! is_array($actions)) {
            return [];
        }

        $out = [];
        foreach ($actions as $key => $def) {
            if (! is_string($key) || ! is_array($def)) {
                continue;
            }
            $label = is_string($def['label'] ?? null) ? $def['label'] : $key;
            $description = is_string($def['description'] ?? null) ? trim($def['description']) : '';
            $runs = is_string($def['runs'] ?? null) ? trim($def['runs']) : '';
            $tooltip = $description;
            if ($runs !== '') {
                $tooltip .= ($tooltip !== '' ? "\n\n" : '').'Shell: '.$runs;
            }
            if ($tooltip === '') {
                $tooltip = $label;
            }

            $out[] = [
                'key'         => $key,
                'label'       => $label,
                'description' => $description,
                'tooltip'     => $tooltip,
            ];
        }

        return $out;
    }
}
