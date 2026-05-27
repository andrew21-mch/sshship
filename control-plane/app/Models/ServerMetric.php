<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServerMetric extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'server_id', 'cpu_percent', 'ram_used_mb', 'ram_total_mb',
        'cpu_iowait_percent', 'cpu_steal_percent',
        'swap_used_mb', 'swap_total_mb',
        'disk_used_gb', 'disk_total_gb', 'load_avg', 'recorded_at',
        'net_rx_kbps', 'net_tx_kbps', 'disk_read_kbps', 'disk_write_kbps',
        'inode_used_percent',
        'filesystems', 'top_processes', 'failed_services',
    ];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
            'filesystems' => 'array',
            'top_processes' => 'array',
            'failed_services' => 'array',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function ramPercent(): float
    {
        if (! $this->ram_total_mb || $this->ram_total_mb == 0) {
            return 0;
        }

        return round(($this->ram_used_mb / $this->ram_total_mb) * 100, 1);
    }

    public function swapPercent(): ?float
    {
        if (! $this->swap_total_mb || $this->swap_total_mb <= 0) {
            return null;
        }

        return round((($this->swap_used_mb ?? 0) / $this->swap_total_mb) * 100, 1);
    }

    public function diskPercent(): float
    {
        if (! $this->disk_total_gb || $this->disk_total_gb == 0) {
            return 0;
        }
        return round(($this->disk_used_gb / $this->disk_total_gb) * 100, 1);
    }
}
