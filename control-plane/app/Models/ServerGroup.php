<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServerGroup extends Model
{
    protected $fillable = [
        'user_id',
        'team_id',
        'name',
        'alerts_override',
        'alert_channel_email',
        'alert_channel_slack',
        'alert_channel_discord',
        'alert_email',
        'alert_slack_webhook',
        'alert_discord_webhook',
    ];

    protected function casts(): array
    {
        return [
            'alerts_override' => 'boolean',
            'alert_channel_email' => 'boolean',
            'alert_channel_slack' => 'boolean',
            'alert_channel_discord' => 'boolean',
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

    public function servers(): HasMany
    {
        return $this->hasMany(Server::class);
    }

    public function alertEmailOrNull(): ?string
    {
        $custom = is_string($this->alert_email) ? trim($this->alert_email) : '';

        return $custom !== '' ? strtolower($custom) : null;
    }
}
