<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServerAlertRule extends Model
{
    protected $fillable = [
        'server_id', 'metric', 'operator', 'threshold',
        'threshold_value', 'threshold_unit',
        'notify_email', 'notify_slack', 'notify_discord',
        'enabled', 'cooldown_minutes', 'last_alerted_at',
        'kind', 'window_minutes', 'breach_count',
        'roc_minutes', 'roc_threshold',
        'snoozed_until', 'notify_recovery',
        'last_state', 'last_value', 'last_evaluated_at',
    ];

    protected function casts(): array
    {
        return [
            'notify_email'   => 'boolean',
            'notify_slack'   => 'boolean',
            'notify_discord' => 'boolean',
            'enabled'        => 'boolean',
            'last_alerted_at'=> 'datetime',
            'snoozed_until'  => 'datetime',
            'notify_recovery'=> 'boolean',
            'last_evaluated_at' => 'datetime',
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
        $thr = $this->threshold_value;
        if (!is_numeric($thr)) {
            $thr = $this->threshold;
        }
        return match ($this->operator) {
            'gt' => $value > (float) $thr,
            'lt' => $value < (float) $thr,
            default => false,
        };
    }

    public function label(): string
    {
        $op = $this->operator === 'gt' ? '>' : '<';
        $unit = $this->threshold_unit ?: '%';
        $thr  = is_numeric($this->threshold_value) ? $this->threshold_value : $this->threshold;
        if ($this->kind === 'rate_of_change') {
            $mins = $this->roc_minutes ?: $this->window_minutes;
            $thr  = $this->roc_threshold ?? $this->threshold;
            return strtoupper($this->metric)." change {$op} {$thr}% in {$mins}m";
        }

        $window = (int) ($this->window_minutes ?? 1);
        $need   = (int) ($this->breach_count ?? 1);
        $suffix = $window > 1 ? " ({$need}/{$window}m)" : '';
        return strtoupper($this->metric)." {$op} {$thr}{$unit}{$suffix}";
    }
}
