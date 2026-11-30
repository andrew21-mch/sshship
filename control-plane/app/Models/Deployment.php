<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Deployment extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_QUEUED  = 'queued';
    public const STATUS_RUNNING = 'running';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED  = 'failed';

    protected $fillable = [
        'project_id',
        'server_id',
        'deployment_group_id',
        'status',
        'executor_job_id',
        'log',
        'error_message',
        'started_at',
        'completed_at',
        'deployed_sha',
        'is_rollback',
        'rolled_back_to_id',
        'preview_environment_id',
        'project_environment_id',
    ];

    protected function casts(): array
    {
        return [
            'started_at'   => 'datetime',
            'completed_at' => 'datetime',
            'is_rollback'  => 'boolean',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /** All sibling deployments in the same multi-server group */
    public function siblings()
    {
        if (! $this->deployment_group_id) {
            return collect();
        }
        return static::where('deployment_group_id', $this->deployment_group_id)
            ->where('id', '!=', $this->id)
            ->with('server:id,name,host')
            ->get();
    }

    public function previewEnvironment(): BelongsTo
    {
        return $this->belongsTo(PreviewEnvironment::class);
    }

    public function projectEnvironment(): BelongsTo
    {
        return $this->belongsTo(ProjectEnvironment::class);
    }

    public function isPreview(): bool
    {
        return $this->preview_environment_id !== null;
    }

    public function rolledBackTo(): BelongsTo
    {
        return $this->belongsTo(Deployment::class, 'rolled_back_to_id');
    }

    public function duration(): ?string
    {
        if (! $this->started_at || ! $this->completed_at) {
            return null;
        }
        $secs = $this->started_at->diffInSeconds($this->completed_at);
        return $secs < 60 ? "{$secs}s" : round($secs / 60, 1).'m';
    }
}
