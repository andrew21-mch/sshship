<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanPrice extends Model
{
    protected $table = 'plan_prices';

    protected $fillable = [
        'plan_id',
        'interval',
        'usd_cents',
        'usd_cents_before_discount',
        'is_active',
    ];

    protected $casts = [
        'usd_cents'                  => 'int',
        'usd_cents_before_discount'  => 'int',
        'is_active'                  => 'bool',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}

