<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectEnvVar;
use App\Services\ServerAppDiscoveryService;
use App\Support\DeployPathResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EnvVarWebController extends Controller
{
    public function __construct(
        private readonly ServerAppDiscoveryService $appDiscovery,
    ) {}

    public function store(Request $request, Project $project): JsonResponse
    {
        abort_if($project->user_id !== $request->user()->id, 404);

        $data = $request->validate([
            'key'   => ['required', 'string', 'max:255', 'regex:/^[A-Z_][A-Z0-9_]*$/i'],
            'value' => ['required', 'string'],
        ]);

        $var = $project->envVars()->updateOrCreate(
            ['key' => strtoupper($data['key'])],
            ['value' => $data['value']],
        );

        return response()->json(['id' => $var->id, 'key' => $var->key], 201);
    }

    public function update(Request $request, Project $project, ProjectEnvVar $envVar): JsonResponse
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if($envVar->project_id !== $project->id, 404);

        $data = $request->validate([
            'value' => ['required', 'string'],
        ]);

        $envVar->update(['value' => $data['value']]);

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, Project $project, ProjectEnvVar $envVar): JsonResponse
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if($envVar->project_id !== $project->id, 404);

        $envVar->delete();

        return response()->json(['ok' => true]);
    }

    public function importFromServer(Request $request, Project $project): JsonResponse
    {
        abort_if($project->user_id !== $request->user()->id, 404);

        $project->loadMissing('server');
        $server = $project->server;
        if (! $server) {
            return response()->json(['ok' => false, 'message' => 'Project has no server assigned.'], 422);
        }

        $path = DeployPathResolver::workDir(trim((string) $project->deploy_path), $project->name);
        $inspect = $this->appDiscovery->inspect($server, $path, 45);
        if (! ($inspect['ok'] ?? false)) {
            return response()->json([
                'ok' => false,
                'message' => $inspect['message'] ?? 'Could not read .env from server.',
                'output' => (string) ($inspect['output'] ?? ''),
            ], 502);
        }

        $envText = '';
        if (is_string($inspect['env_b64'] ?? null) && $inspect['env_b64']) {
            $raw = base64_decode((string) $inspect['env_b64'], true);
            if (is_string($raw)) {
                $envText = $raw;
            }
        }
        if (trim($envText) === '') {
            return response()->json(['ok' => false, 'message' => 'No .env found at '.$path], 422);
        }

        $pairs = $this->parseDotEnv($envText);
        $count = 0;
        foreach ($pairs as $k => $v) {
            ProjectEnvVar::query()->updateOrCreate(
                ['project_id' => $project->id, 'environment_id' => null, 'key' => $k],
                ['value' => $v],
            );
            $count++;
        }

        return response()->json(['ok' => true, 'count' => $count]);
    }

    /**
     * @return array<string, string>
     */
    private function parseDotEnv(string $raw): array
    {
        $lines = preg_split("/\r\n|\r|\n/", $raw) ?: [];
        $out = [];
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (! str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            if ($k === '') {
                continue;
            }
            $v = trim($v);
            if ((str_starts_with($v, '"') && str_ends_with($v, '"')) || (str_starts_with($v, "'") && str_ends_with($v, "'"))) {
                $v = substr($v, 1, -1);
            }
            $out[$k] = $v;
        }
        return $out;
    }
}
