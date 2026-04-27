<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServerDowntimeRisk extends Model
{
    protected $table = 'server_downtime_risks';

    protected $fillable = [
        'server_id',
        'score',
        'level',
        'reasons',
        'last_computed_at',
        'last_notified_at',
        'last_notified_level',
    ];

    protected function casts(): array
    {
        return [
            'reasons' => 'array',
            'last_computed_at' => 'datetime',
            'last_notified_at' => 'datetime',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}

