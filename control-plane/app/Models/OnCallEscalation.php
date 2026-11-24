<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnCallEscalation extends Model
{
    public const SOURCE_SERVER_UNREACHABLE = 'server_unreachable';

    public const SOURCE_UPTIME = 'uptime';

    public const SOURCE_PROJECT_HEALTH = 'project_health';

    public const SOURCE_DISK_GROWTH = 'disk_growth';

    protected $fillable = [
        'team_id',
        'source_type',
        'source_id',
        'server_id',
        'primary_user_id',
        'backup_user_id',
        'escalation_minutes',
        'notify_channels',
        'title',
        'body',
        'link',
        'chat_context',
        'primary_notified_at',
        'backup_notified_at',
        'acknowledged_at',
        'acknowledged_by_user_id',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'escalation_minutes' => 'integer',
            'notify_channels' => 'array',
            'primary_notified_at' => 'datetime',
            'backup_notified_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function primaryUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'primary_user_id');
    }

    public function backupUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'backup_user_id');
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function isOpen(): bool
    {
        return $this->resolved_at === null;
    }

    public function dueForBackupEscalation(): bool
    {
        if ($this->resolved_at || $this->acknowledged_at || $this->backup_notified_at || ! $this->backup_user_id || ! $this->primary_notified_at) {
            return false;
        }

        $minutes = max(5, (int) $this->escalation_minutes);

        return $this->primary_notified_at->copy()->addMinutes($minutes)->isPast();
    }

    /**
     * @return list<string>
     */
    public function channels(): array
    {
        $channels = is_array($this->notify_channels) ? $this->notify_channels : ['email'];
        $allowed = ['email', 'slack', 'discord', 'pagerduty', 'opsgenie', 'webhook', 'sms', 'whatsapp', 'telegram', 'push'];

        return array_values(array_intersect($channels, $allowed)) ?: ['email'];
    }
}
