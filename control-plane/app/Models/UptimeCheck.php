<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class UptimeCheck extends Model
{
    public const TYPE_HTTP = 'http';

    public const TYPE_TCP = 'tcp';

    public const TYPE_HEARTBEAT = 'heartbeat';

    public const VANTAGE_AUTO = 'auto';

    public const VANTAGE_CONTROL_PLANE = 'control_plane';

    public const VANTAGE_SERVER = 'server';

    public const VANTAGE_DUAL = 'dual';

    protected $fillable = [
        'user_id',
        'team_id',
        'server_id',
        'project_id',
        'name',
        'enabled',
        'type',
        'url',
        'expected_status',
        'keyword',
        'keyword_mode',
        'check_ssl',
        'ssl_warn_days',
        'heartbeat_token',
        'heartbeat_grace_seconds',
        'last_heartbeat_at',
        'vantage',
        'host',
        'port',
        'interval_seconds',
        'timeout_seconds',
        'failure_threshold',
        'recovery_threshold',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'check_ssl' => 'boolean',
            'ssl_warn_days' => 'integer',
            'heartbeat_grace_seconds' => 'integer',
            'last_heartbeat_at' => 'datetime',
        ];
    }

    public static function mintHeartbeatToken(): string
    {
        return Str::lower(Str::ulid().Str::random(16));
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

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(UptimeCheckResult::class);
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(UptimeIncident::class);
    }

    public function openIncident(): HasOne
    {
        return $this->hasOne(UptimeIncident::class)->where('status', 'open');
    }
}
