<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use App\Models\UptimeCheckResult;
use App\Models\UptimeIncident;

class UptimeCheck extends Model
{
    public const TYPE_HTTP = 'http';
    public const TYPE_TCP = 'tcp';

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

