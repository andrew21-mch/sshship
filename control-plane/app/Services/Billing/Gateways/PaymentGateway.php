<?php

namespace App\Services\Billing\Gateways;

use App\Models\BillingPayment;
use App\Services\Billing\GatewayStatus;

/**
 * A payment provider. Gateways without credentials report isConfigured() === false
 * and are hidden from checkout, so code can ship before keys are added.
 */
interface PaymentGateway
{
    /** Stored in billing_payments.provider. */
    public function code(): string;

    /** Shown at checkout. */
    public function label(): string;

    /** Short helper line under the label (e.g. "MTN, Orange, Airtel"). */
    public function description(string $country): string;

    /** 'momo' gateways need a phone number; 'redirect' gateways send the payer to a hosted page. */
    public function kind(): string;

    public function isConfigured(): bool;

    /** ISO-3166 alpha-2 country codes this gateway can charge in; ['*'] means any. */
    public function countries(): array;

    /** Currency the payer is charged in for a country (e.g. CM → XAF). */
    public function currencyFor(string $country): string;

    /**
     * Start the charge. The payment row already exists with amount/currency/reference set.
     * Must set provider_resource_id when the provider returns one.
     *
     * @param  array{phone?: string|null, email?: string|null, name?: string|null, return_url: string, callback_url: string}  $context
     */
    public function initiate(BillingPayment $payment, array $context): GatewayResult;

    /** Ask the provider's API for the current status. Never derived from webhook bodies. */
    public function fetchStatus(BillingPayment $payment): GatewayStatus;
}
