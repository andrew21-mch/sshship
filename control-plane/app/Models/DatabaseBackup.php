<?php

namespace App\Models;

use App\Casts\SecretsEncrypted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatabaseBackup extends Model
{
    protected $fillable = [
        'project_id', 'server_id', 'name', 'db_type', 'db_host', 'db_port', 'db_name',
        'db_user', 'db_password', 'execution_mode', 'docker_container', 'docker_compose_service', 'docker_compose_path',
        'docker_env_mode', 'docker_env_user_key', 'docker_env_password_key', 'docker_env_db_key',
        'schedule', 'enabled',
        'storage_type', 'storage_path', 'keep_count',
        's3_bucket', 's3_region', 's3_key', 's3_secret', 's3_endpoint',
        'storage_service_id',
        'notify_on_success', 'notify_on_failure', 'notify_email',
        'last_run_at', 'last_status', 'last_file', 'last_size_bytes', 'last_output',
    ];

    protected $hidden = ['db_password', 's3_key', 's3_secret'];

    protected function casts(): array
    {
        return [
            'enabled'           => 'boolean',
            'notify_on_success' => 'boolean',
            'notify_on_failure' => 'boolean',
            'keep_count'        => 'integer',
            'last_run_at'       => 'datetime',
            'db_password'       => SecretsEncrypted::class,
            's3_key'            => SecretsEncrypted::class,
            's3_secret'         => SecretsEncrypted::class,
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

    public function targetServer(): ?Server
    {
        $this->loadMissing('server', 'project.server');

        return $this->server ?? $this->project?->server;
    }

    public function owner(): ?User
    {
        $this->loadMissing('project.user', 'server.user');

        return $this->project?->user ?? $this->server?->user;
    }

    public function dashboardUrl(): string
    {
        $this->loadMissing('project', 'server');
        if ($this->project_id && $this->project) {
            return route('backups.index', $this->project);
        }
        if ($this->server_id && $this->server) {
            return route('servers.backups.index', $this->server);
        }

        return url('/dashboard');
    }

    public function storageService(): BelongsTo
    {
        return $this->belongsTo(StorageService::class);
    }

    public function lastSizeHuman(): string
    {
        if (! $this->last_size_bytes) {
            return '—';
        }
        $bytes = $this->last_size_bytes;
        foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
            if ($bytes < 1024) {
                return round($bytes, 1).' '.$unit;
            }
            $bytes /= 1024;
        }
        return round($bytes, 1).' TB';
    }

    public function nextRunAt(): ?\Carbon\Carbon
    {
        try {
            $cron = new \Cron\CronExpression($this->schedule);
            $next = $cron->getNextRunDate(now(), 0, false, config('app.timezone', 'UTC'));

            return \Carbon\Carbon::instance($next);
        } catch (\Throwable) {
            return null;
        }
    }
}
