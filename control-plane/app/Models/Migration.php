<?php

namespace App\Models;

use App\Casts\SecretsEncrypted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Migration extends Model
{
    protected $table = 'project_migrations';

    public const STATUS_QUEUED  = 'queued';
    public const STATUS_RUNNING = 'running';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED  = 'failed';

    protected $fillable = [
        'user_id',
        'team_id',
        'project_id',
        'source_server_id',
        'target_server_id',
        'status',
        'executor_job_id',
        'migrate_files',
        'files_paths',
        'db_engine',
        'db_name',
        'db_host',
        'db_port',
        'db_user',
        'db_password',
        'mongo_uri',
        'log',
        'error_message',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'migrate_files' => 'boolean',
            'db_port'       => 'integer',
            'started_at'    => 'datetime',
            'completed_at'  => 'datetime',
            'db_password'   => SecretsEncrypted::class,
            'mongo_uri'     => SecretsEncrypted::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function sourceServer(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'source_server_id');
    }

    public function targetServer(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'target_server_id');
    }

    public function filesPathsArray(): array
    {
        $raw = (string) ($this->files_paths ?? '');
        $lines = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $raw) ?: []));

        return array_values(array_unique($lines));
    }
}

