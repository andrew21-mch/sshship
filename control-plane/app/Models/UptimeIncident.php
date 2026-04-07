<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UptimeIncident extends Model
{
    protected $fillable = [
        'uptime_check_id',
        'status',
        'started_at',
        'resolved_at',
        'last_latency_ms',
        'last_http_status',
        'last_error_message',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function check(): BelongsTo
    {
        return $this->belongsTo(UptimeCheck::class, 'uptime_check_id');
    }
}

