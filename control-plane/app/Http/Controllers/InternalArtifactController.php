<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InternalArtifactController extends Controller
{
    public function show(Project $project): BinaryFileResponse|Response
    {
        if (! $project->upload_path) {
            abort(404);
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($project->upload_path)) {
            abort(404);
        }

        return response()->file($disk->path($project->upload_path));
    }
}
