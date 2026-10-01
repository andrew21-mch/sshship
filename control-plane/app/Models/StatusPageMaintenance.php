<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatusPageMaintenance extends Model
{
    protected $fillable = [
        'status_page_id',
        'title',
        'body',
        'starts_at',
        'ends_at',
        'notify_subscribers',
        'notified_at',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'notify_subscribers' => 'boolean',
            'notified_at' => 'datetime',
        ];
    }

    public function statusPage(): BelongsTo
    {
        return $this->belongsTo(StatusPage::class);
    }

    public function isActiveAt(?\DateTimeInterface $at = null): bool
    {
        $at = $at ? \Carbon\Carbon::instance($at) : now();

        return $this->starts_at <= $at && $this->ends_at > $at;
    }
}
