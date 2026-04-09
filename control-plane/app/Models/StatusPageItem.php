<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatusPageItem extends Model
{
    protected $fillable = [
        'status_page_id',
        'uptime_check_id',
        'sort_order',
    ];

    public function page(): BelongsTo
    {
        return $this->belongsTo(StatusPage::class, 'status_page_id');
    }

    public function check(): BelongsTo
    {
        return $this->belongsTo(UptimeCheck::class, 'uptime_check_id');
    }
}

