<?php

namespace App\Models;

use App\Casts\SecretsEncrypted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    public const TYPE_GIT    = 'git';
    public const TYPE_UPLOAD = 'upload';
    public const TYPE_DOCKER = 'docker';

    public const HEALTH_UNKNOWN = 'unknown';
    public const HEALTH_UP      = 'up';
    public const HEALTH_DOWN    = 'down';

    protected $fillable = [
        'user_id',
        'server_id',
        'name',
        'deployment_type',
        'repo_url',
        'branch',
        'upload_path',
        'deploy_path',
        'build_commands',
        'git_deploy_key',
        'git_http_token',
        'webhook_secret',
        'nginx_enabled',
        'nginx_domain',
        'nginx_upstream_port',
        'nginx_config',
        'load_balance_enabled',
        'load_balance_entry_server_id',
        'load_balance_backend_port',
        'load_balance_sticky',
        'health_check_url',
        'health_check_status',
        'health_check_checked_at',
        'ssl_enabled',
        'ssl_email',
        'ssl_expires_at',
        'ssl_checked_at',
        'ssl_setup_status',
        'ssl_setup_error',
        'ssl_setup_log',
        'ssl_setup_started_at',
        'ssl_include_www',
        'notify_on_success',
        'notify_on_failure',
        'notify_email',
        'notify_slack_url',
        'notify_discord_url',
        'restart_command',
        'zero_downtime',
        'keep_releases',
        'team_id',
        'previews_enabled',
        'preview_domain',
        'preview_https',
        'preview_inherit_env',
        'preview_env',
        'preview_build_commands',
        'preview_start_command',
        'preview_stop_command',
        'preview_nginx_template',
        'preview_ttl_days',
    ];

    /** @var list<string> */
    protected $hidden = [
        'git_deploy_key',
        'git_http_token',
        'webhook_secret',
        'notify_slack_url',
        'notify_discord_url',
        'preview_env',
    ];

    protected function casts(): array
    {
        return [
            'build_commands'          => 'array',
            'nginx_enabled'           => 'boolean',
            'nginx_upstream_port'     => 'integer',
            'load_balance_enabled'    => 'boolean',
            'load_balance_sticky'     => 'boolean',
            'load_balance_backend_port' => 'integer',
            'ssl_enabled'             => 'boolean',
            'notify_on_success'       => 'boolean',
            'notify_on_failure'       => 'boolean',
            'zero_downtime'           => 'boolean',
            'keep_releases'           => 'integer',
            'health_check_checked_at' => 'datetime',
            'ssl_expires_at'          => 'datetime',
            'ssl_checked_at'          => 'datetime',
            'ssl_setup_started_at'    => 'datetime',
            'ssl_include_www'         => 'boolean',
            'git_deploy_key'          => SecretsEncrypted::class,
            'git_http_token'          => SecretsEncrypted::class,
            'webhook_secret'          => SecretsEncrypted::class,
            'previews_enabled'        => 'boolean',
            'preview_https'           => 'boolean',
            'preview_inherit_env'     => 'boolean',
            'preview_env'             => SecretsEncrypted::class,
            'preview_build_commands'  => 'array',
            'preview_ttl_days'        => 'integer',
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

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function loadBalanceEntryServer(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'load_balance_entry_server_id');
    }

    /** Servers that receive a deploy for this project (primary + pivot, de-duplicated). Primary is first. */
    public function deployServers(): Collection
    {
        $this->loadMissing('server');
        $primary = $this->server;
        $additional = $this->servers()->get();

        if ($additional->isEmpty()) {
            return collect(array_filter([$primary]));
        }

        $byId = collect();
        if ($primary) {
            $byId->put($primary->id, $primary);
        }
        foreach ($additional as $server) {
            $byId->put($server->id, $server);
        }

        return $byId->values();
    }

    public function deployments(): HasMany
    {
        return $this->hasMany(Deployment::class);
    }

    public function envVars(): HasMany
    {
        return $this->hasMany(ProjectEnvVar::class);
    }

    public function cronJobs(): HasMany
    {
        return $this->hasMany(CronJob::class);
    }

    /** All servers this project deploys to (including primary) */
    public function servers(): BelongsToMany
    {
        return $this->belongsToMany(Server::class, 'project_servers')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public function environments(): HasMany
    {
        return $this->hasMany(ProjectEnvironment::class);
    }

    public function previewEnvironments(): HasMany
    {
        return $this->hasMany(PreviewEnvironment::class);
    }

    /**
     * Folder-safe name, identical to the executor's slugify() so both sides agree on paths.
     */
    public function slug(): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(trim((string) $this->name))), '-');

        return $slug !== '' ? $slug : 'project-'.$this->id;
    }

    /**
     * Preview-only env overrides, parsed from KEY=VALUE lines.
     *
     * @return array<string, string>
     */
    public function previewEnvOverrides(): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $this->preview_env) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $k) !== 1) {
                continue;
            }
            $v = trim($v);
            if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && $v[-1] === $v[0]) {
                $v = substr($v, 1, -1);
            }
            $out[$k] = $v;
        }

        return $out;
    }

    public function databaseBackups(): HasMany
    {
        return $this->hasMany(DatabaseBackup::class);
    }

    /** ssl_expires_at / ssl_checked_at helpers */
    public function sslDaysRemaining(): ?int
    {
        if (! $this->ssl_expires_at) {
            return null;
        }
        return (int) now()->diffInDays($this->ssl_expires_at, false);
    }

    public function sslStatus(): string
    {
        $days = $this->sslDaysRemaining();
        if ($days === null) return 'unknown';
        if ($days < 0)  return 'expired';
        if ($days < 14) return 'expiring';
        return 'valid';
    }
}
