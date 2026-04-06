<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServerAlertRule extends Model
{
    protected $fillable = [
        'server_id', 'metric', 'operator', 'threshold',
        'notify_email', 'notify_slack', 'notify_discord',
        'enabled', 'cooldown_minutes', 'last_alerted_at',
    ];

    protected function casts(): array
    {
        return [
            'notify_email'   => 'boolean',
            'notify_slack'   => 'boolean',
            'notify_discord' => 'boolean',
            'enabled'        => 'boolean',
            'last_alerted_at'=> 'datetime',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function isCooledDown(): bool
    {
        if (! $this->last_alerted_at) {
            return true;
        }
        return $this->last_alerted_at->addMinutes($this->cooldown_minutes)->isPast();
    }

    public function checkValue(float $value): bool
    {
        return match ($this->operator) {
            'gt' => $value > $this->threshold,
            'lt' => $value < $this->threshold,
            default => false,
        };
    }

    public function label(): string
    {
        $op = $this->operator === 'gt' ? '>' : '<';
        return strtoupper($this->metric)." {$op} {$this->threshold}%";
    }
}
