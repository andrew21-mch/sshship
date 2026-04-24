<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingPayment extends Model
{
    protected $table = 'billing_payments';

    protected $fillable = [
        'team_id',
        'user_id',
        'provider',
        'provider_resource_id',
        'provider_reference',
        'status',
        'currency',
        'amount_cents',
        'plan_code',
        'interval',
        'payer_phone',
        'provider_payload',
        'paid_at',
    ];

    protected $casts = [
        'amount_cents'      => 'int',
        'provider_payload'  => 'array',
        'paid_at'           => 'datetime',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

