<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServerFilesystemDaily extends Model
{
    protected $fillable = [
        'server_id',
        'mount',
        'fs',
        'snapshot_date',
        'used_gb',
        'size_gb',
        'avail_gb',
        'use_percent',
    ];

    protected function casts(): array
    {
        return [
            'snapshot_date' => 'date',
            'used_gb' => 'float',
            'size_gb' => 'float',
            'avail_gb' => 'float',
            'use_percent' => 'float',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
