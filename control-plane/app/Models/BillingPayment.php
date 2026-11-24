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
        'plan_applied_at',
        'country',
        'failure_reason',
    ];

    public const STATUS_INITIATED = 'initiated';
    public const STATUS_PENDING = 'pending';
    public const STATUS_PAID = 'paid';
    public const STATUS_FAILED = 'failed';

    protected $casts = [
        'amount_cents'      => 'int',
        'provider_payload'  => 'array',
        'paid_at'           => 'datetime',
        'plan_applied_at'   => 'datetime',
    ];

    /** Charged amount in major units (e.g. 3000.0 XAF, 4.99 USD). */
    public function amountMajor(): float
    {
        return $this->amount_cents / 100;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_INITIATED, self::STATUS_PENDING], true);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

