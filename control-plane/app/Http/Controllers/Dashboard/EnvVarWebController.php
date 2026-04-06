<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectEnvVar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EnvVarWebController extends Controller
{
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
}
