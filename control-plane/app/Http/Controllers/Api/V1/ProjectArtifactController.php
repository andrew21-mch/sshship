<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProjectArtifactController extends Controller
{
    public function store(Request $request, Project $project): JsonResponse
    {
        abort_if($project->user_id !== $request->user()->id, 404);
        abort_if($project->deployment_type !== Project::TYPE_UPLOAD, 422);

        $maxKb = (int) config('executor.upload_max_kb', 51200);

        $request->validate([
            'file' => ['required', 'file', 'mimes:zip', 'max:'.$maxKb],
        ]);

        $file = $request->file('file');
        $name = Str::uuid()->toString().'.zip';
        $path = $file->storeAs('artifacts', $name, ['disk' => 'local']);

        $project->update(['upload_path' => $path]);

        AuditLog::record('artifact.uploaded', $project, [
            'path' => $path,
            'size' => Storage::disk('local')->size($path),
        ], $request->user());

        return response()->json([
            'upload_path' => $path,
            'size' => Storage::disk('local')->size($path),
        ], 201);
    }
}
