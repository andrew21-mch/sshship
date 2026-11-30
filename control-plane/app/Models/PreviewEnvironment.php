<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A short-lived deploy of one pull/merge request, served at pr-<n>.<project preview domain>.
 */
class PreviewEnvironment extends Model
{
    public const STATUS_QUEUED     = 'queued';
    public const STATUS_DEPLOYING  = 'deploying';
    public const STATUS_READY      = 'ready';
    public const STATUS_FAILED     = 'failed';
    public const STATUS_DESTROYING = 'destroying';
    public const STATUS_DESTROYED  = 'destroyed';

    /** Statuses that hold a port, a folder and a vhost on the server. */
    public const ACTIVE_STATUSES = [
        self::STATUS_QUEUED,
        self::STATUS_DEPLOYING,
        self::STATUS_READY,
        self::STATUS_FAILED,
        self::STATUS_DESTROYING,
    ];

    public const PROVIDER_GITHUB = 'github';
    public const PROVIDER_GITLAB = 'gitlab';

    protected $fillable = [
        'project_id',
        'server_id',
        'provider',
        'pr_number',
        'title',
        'branch',
        'head_sha',
        'author',
        'pr_url',
        'status',
        'hostname',
        'port',
        'last_deployment_id',
        'comment_id',
        'error_message',
        'last_activity_at',
        'destroyed_at',
    ];

    protected function casts(): array
    {
        return [
            'pr_number'        => 'integer',
            'port'             => 'integer',
            'last_activity_at' => 'datetime',
            'destroyed_at'     => 'datetime',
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

    public function deployments(): HasMany
    {
        return $this->hasMany(Deployment::class);
    }

    public function lastDeployment(): BelongsTo
    {
        return $this->belongsTo(Deployment::class, 'last_deployment_id');
    }

    /** @param Builder<PreviewEnvironment> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function url(): ?string
    {
        if (! $this->hostname) {
            return null;
        }
        $scheme = $this->project?->preview_https ? 'https' : 'http';

        return $scheme.'://'.$this->hostname;
    }

    /** "myapp-pr-42": folder name, Compose project name and process name on the server. */
    public function slug(): string
    {
        return $this->project->slug().'-pr-'.$this->pr_number;
    }
}
