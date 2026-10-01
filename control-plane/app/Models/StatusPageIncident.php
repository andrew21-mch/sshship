<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StatusPageIncident extends Model
{
    public const STATUS_INVESTIGATING = 'investigating';

    public const STATUS_IDENTIFIED = 'identified';

    public const STATUS_MONITORING = 'monitoring';

    public const STATUS_RESOLVED = 'resolved';

    protected $fillable = [
        'status_page_id',
        'title',
        'status',
        'impact',
        'notify_subscribers',
        'resolved_at',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'notify_subscribers' => 'boolean',
            'resolved_at' => 'datetime',
        ];
    }

    public function statusPage(): BelongsTo
    {
        return $this->belongsTo(StatusPage::class);
    }

    public function updates(): HasMany
    {
        return $this->hasMany(StatusPageIncidentUpdate::class)->orderBy('id');
    }

    public function isOpen(): bool
    {
        return $this->status !== self::STATUS_RESOLVED && $this->resolved_at === null;
    }
}
