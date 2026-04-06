<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VpsOrder extends Model
{
    public const PROVIDER_CONTABO = 'contabo';

    public const STATUS_PENDING_PAYMENT = 'pending_payment';
    public const STATUS_PAID            = 'paid';
    public const STATUS_PROVISIONING    = 'provisioning';
    public const STATUS_READY           = 'ready';
    public const STATUS_FAILED          = 'failed';
    public const STATUS_CANCELLED       = 'cancelled';

    protected $fillable = [
        'user_id',
        'team_id',
        'provider',
        'plan_code',
        'region',
        'term',
        'ssh_public_key',
        'hostname',
        'status',
        'provider_instance_id',
        'ipv4',
        'ipv6',
        'stripe_checkout_session_id',
        'stripe_customer_id',
        'stripe_subscription_id',
        'stripe_payment_intent_id',
        'error_message',
    ];

    protected function casts(): array
    {
        return [];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function isReady(): bool
    {
        return $this->status === self::STATUS_READY && is_string($this->ipv4) && $this->ipv4 !== '';
    }
}

