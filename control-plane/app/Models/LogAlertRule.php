<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LogAlertRule extends Model
{
    public const SOURCE_DOCKER = 'docker';
    public const SOURCE_SYSTEMD = 'systemd';
    public const SOURCE_PM2 = 'pm2';

    protected $fillable = [
        'server_id',
        'user_id',
        'source',
        'target',
        'pattern',
        'window_minutes',
        'threshold_count',
        'notify_email',
        'notify_slack',
        'notify_discord',
        'enabled',
        'cooldown_minutes',
        'last_alerted_at',
    ];

    protected function casts(): array
    {
        return [
            'notify_email' => 'boolean',
            'notify_slack' => 'boolean',
            'notify_discord' => 'boolean',
            'enabled' => 'boolean',
            'last_alerted_at' => 'datetime',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isCooledDown(): bool
    {
        if (! $this->last_alerted_at) {
            return true;
        }
        return $this->last_alerted_at->addMinutes((int) $this->cooldown_minutes)->isPast();
    }
}

