<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CronJob extends Model
{
    protected $fillable = [
        'project_id', 'name', 'schedule', 'command',
        'enabled', 'last_run_at', 'last_status', 'last_output',
    ];

    protected function casts(): array
    {
        return [
            'enabled'     => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** Parse cron expression into human-readable text */
    public function scheduleHuman(): string
    {
        return match ($this->schedule) {
            '* * * * *'   => 'Every minute',
            '*/5 * * * *' => 'Every 5 minutes',
            '*/10 * * * *'=> 'Every 10 minutes',
            '*/15 * * * *'=> 'Every 15 minutes',
            '*/30 * * * *'=> 'Every 30 minutes',
            '0 * * * *'   => 'Every hour',
            '0 */6 * * *' => 'Every 6 hours',
            '0 0 * * *'   => 'Daily at midnight',
            '0 8 * * *'   => 'Daily at 8am',
            '0 0 * * 0'   => 'Weekly (Sunday)',
            '0 0 1 * *'   => 'Monthly (1st)',
            default       => $this->schedule,
        };
    }
}
