<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatusPageIncidentUpdate extends Model
{
    protected $fillable = [
        'status_page_incident_id',
        'status',
        'body',
        'notify_subscribers',
        'notified_at',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'notify_subscribers' => 'boolean',
            'notified_at' => 'datetime',
        ];
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(StatusPageIncident::class, 'status_page_incident_id');
    }
}
