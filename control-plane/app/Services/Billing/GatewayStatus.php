<?php

namespace App\Services\Billing;

use App\Models\BillingPayment;

/**
 * Normalised payment status as reported by a provider's own API.
 */
final class GatewayStatus
{
    public const PAID = 'paid';
    public const FAILED = 'failed';
    public const PENDING = 'pending';

    /**
     * @param  array<string,mixed>|null  $raw
     */
    public function __construct(
        public readonly string $state,
        public readonly ?int $amountCents = null,
        public readonly ?string $currency = null,
        public readonly ?string $failureReason = null,
        public readonly ?array $raw = null,
    ) {
    }

    /**
     * True when the provider-reported amount/currency covers what we charged.
     * A provider that does not report an amount is accepted (verified by reference instead).
     */
    public function matchesAmount(BillingPayment $payment): bool
    {
        if ($this->currency !== null && strtoupper($this->currency) !== strtoupper((string) $payment->currency)) {
            return false;
        }
        if ($this->amountCents !== null && $this->amountCents < (int) $payment->amount_cents) {
            return false;
        }

        return true;
    }

    /** Convert a provider amount ("3000", 3000, "4.99") to our ×100 representation. */
    public static function toCents(mixed $amount): ?int
    {
        if ($amount === null || $amount === '' || ! is_numeric($amount)) {
            return null;
        }

        return (int) round(((float) $amount) * 100);
    }
}
