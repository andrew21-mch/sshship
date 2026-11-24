<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamOnCallSetting extends Model
{
    protected $fillable = [
        'team_id',
        'enabled',
        'primary_user_id',
        'backup_user_id',
        'active_rotation_id',
        'timezone',
        'escalation_minutes',
        'notify_channels',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'escalation_minutes' => 'integer',
            'notify_channels' => 'array',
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

    public function activeRotation(): BelongsTo
    {
        return $this->belongsTo(OnCallRotation::class, 'active_rotation_id');
    }

    /**
     * @return list<string>
     */
    public function channels(): array
    {
        $channels = is_array($this->notify_channels) ? $this->notify_channels : ['email'];
        $allowed = ['email', 'slack', 'discord', 'pagerduty', 'opsgenie', 'webhook', 'sms', 'whatsapp', 'telegram', 'push'];

        return array_values(array_intersect($channels, $allowed));
    }
}
