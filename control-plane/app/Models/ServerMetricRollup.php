<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServerMetricRollup extends Model
{
    protected $fillable = [
        'server_id',
        'granularity',
        'period_start',
        'cpu_avg',
        'cpu_max',
        'ram_avg',
        'disk_avg',
        'swap_avg',
        'inode_avg',
        'samples',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'datetime',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}

