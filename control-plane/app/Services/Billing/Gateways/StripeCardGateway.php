<?php

namespace App\Services\Billing\Gateways;

use App\Models\BillingPayment;
use App\Services\Billing\GatewayStatus;
use Laravel\Cashier\Cashier;

/** International card via Stripe Checkout (one-time payment, USD). */
class StripeCardGateway implements PaymentGateway
{
    public function code(): string
    {
        return 'stripe';
    }

    public function label(): string
    {
        return 'International card';
    }

    public function description(string $country): string
    {
        return 'Visa · Mastercard · Amex (USD)';
    }

    public function kind(): string
    {
        return 'redirect';
    }

    public function isConfigured(): bool
    {
        return (string) config('cashier.secret') !== '';
    }

    public function countries(): array
    {
        return ['*'];
    }

    public function currencyFor(string $country): string
    {
        return 'USD';
    }

    public function initiate(BillingPayment $payment, array $context): GatewayResult
    {
        $session = Cashier::stripe()->checkout->sessions->create([
            'mode' => 'payment',
            'payment_method_types' => ['card'],
            'client_reference_id' => (string) $payment->provider_reference,
            'customer_email' => $context['email'] ?? null,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'usd',
                    'unit_amount' => (int) $payment->amount_cents,
                    'product_data' => ['name' => (string) ($context['description'] ?? 'sshship plan')],
                ],
            ]],
            'metadata' => [
                'billing_payment_id' => (string) $payment->id,
                'team_id' => (string) $payment->team_id,
                'plan' => (string) $payment->plan_code,
                'interval' => (string) $payment->interval,
            ],
            'success_url' => $context['return_url'].(str_contains($context['return_url'], '?') ? '&' : '?').'stripe_session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => (string) ($context['cancel_url'] ?? $context['return_url']),
        ]);

        $payment->provider_resource_id = (string) $session->id;
        $payment->save();

        return GatewayResult::redirect((string) $session->url);
    }

    public function fetchStatus(BillingPayment $payment): GatewayStatus
    {
        $id = (string) $payment->provider_resource_id;
        if ($id === '') {
            return new GatewayStatus(GatewayStatus::PENDING);
        }

        $session = Cashier::stripe()->checkout->sessions->retrieve($id);
        $raw = $session->toArray();

        if (($session->client_reference_id ?? null) !== null
            && (string) $session->client_reference_id !== (string) $payment->provider_reference) {
            return new GatewayStatus(GatewayStatus::FAILED, failureReason: 'Reference mismatch.', raw: $raw);
        }

        $state = match (true) {
            (string) ($session->payment_status ?? '') === 'paid' => GatewayStatus::PAID,
            (string) ($session->status ?? '') === 'expired' => GatewayStatus::FAILED,
            default => GatewayStatus::PENDING,
        };

        return new GatewayStatus(
            $state,
            isset($session->amount_total) ? (int) $session->amount_total : null, // Stripe cents == our ×100
            isset($session->currency) ? strtoupper((string) $session->currency) : null,
            $state === GatewayStatus::FAILED ? 'Checkout session expired.' : null,
            $raw,
        );
    }
}
