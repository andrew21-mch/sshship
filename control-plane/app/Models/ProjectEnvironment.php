<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectEnvironment extends Model
{
    protected $fillable = [
        'project_id', 'name', 'branch', 'server_id', 'deploy_path', 'is_default',
    ];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function envVars(): HasMany
    {
        return $this->hasMany(ProjectEnvVar::class, 'environment_id');
    }

    /** Resolved values — falls back to project-level vars for missing keys */
    public function resolvedEnvVars(): array
    {
        $project = $this->pluck('key', 'value') ?? [];
        $env     = $this->envVars()->pluck('value', 'key')->toArray();
        return array_merge(
            $this->project->envVars()->whereNull('environment_id')->pluck('value', 'key')->toArray(),
            $env
        );
    }
}
