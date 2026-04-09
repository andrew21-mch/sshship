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
        'net_rx_avg',
        'net_tx_avg',
        'disk_read_avg',
        'disk_write_avg',
        'iowait_avg',
        'steal_avg',
        'net_rx_max',
        'net_tx_max',
        'disk_read_max',
        'disk_write_max',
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

