<?php

namespace App\Services\Billing\Gateways;

use App\Models\BillingPayment;
use App\Services\Billing\GatewayStatus;
use App\Services\Billing\TranzakClient;

/** Tranzak — MTN / Orange Mobile Money, Cameroon (XAF). */
class TranzakGateway implements PaymentGateway
{
    public function code(): string
    {
        return 'tranzak';
    }

    public function label(): string
    {
        return 'Mobile Money';
    }

    public function description(string $country): string
    {
        return 'MTN MoMo · Orange Money';
    }

    public function kind(): string
    {
        return 'momo';
    }

    public function isConfigured(): bool
    {
        return (string) config('stackpilot.billing.tranzak_app_id') !== ''
            && (string) config('stackpilot.billing.tranzak_api_key') !== '';
    }

    public function countries(): array
    {
        return ['CM'];
    }

    public function currencyFor(string $country): string
    {
        return 'XAF';
    }

    public function initiate(BillingPayment $payment, array $context): GatewayResult
    {
        $resp = TranzakClient::fromConfig()->createMobileWalletCharge([
            'amount' => (int) round($payment->amountMajor()),
            'currencyCode' => 'XAF',
            'description' => (string) ($context['description'] ?? 'sshship plan'),
            'mchTransactionRef' => (string) $payment->provider_reference,
            'mobileWalletNumber' => (string) ($context['phone'] ?? ''),
            'returnUrl' => $context['return_url'],
            'callbackUrl' => $context['callback_url'],
        ]);

        $requestId = (string) ($resp['data']['requestId'] ?? '');
        if ($requestId !== '') {
            $payment->provider_resource_id = $requestId;
        }
        $payment->provider_payload = $resp;
        $payment->save();

        // Even if the create response says SUCCESSFUL, confirm via request details before granting.
        return GatewayResult::pending($resp);
    }

    public function fetchStatus(BillingPayment $payment): GatewayStatus
    {
        $rid = (string) $payment->provider_resource_id;
        if ($rid === '') {
            return new GatewayStatus(GatewayStatus::PENDING);
        }

        $resp = TranzakClient::fromConfig()->requestDetails($rid);
        $data = is_array($resp['data'] ?? null) ? $resp['data'] : [];
        $status = strtoupper((string) ($data['status'] ?? ''));

        // Guard against a request id that belongs to a different charge.
        $ref = (string) ($data['mchTransactionRef'] ?? '');
        if ($ref !== '' && $ref !== (string) $payment->provider_reference) {
            return new GatewayStatus(GatewayStatus::FAILED, failureReason: 'Reference mismatch.', raw: $resp);
        }

        $state = match (true) {
            in_array($status, ['SUCCESSFUL', 'SUCCESS', 'COMPLETED'], true) => GatewayStatus::PAID,
            in_array($status, ['FAILED', 'CANCELLED', 'CANCELED', 'VOIDED', 'EXPIRED', 'REFUNDED', 'REVERSED'], true) => GatewayStatus::FAILED,
            default => GatewayStatus::PENDING,
        };

        return new GatewayStatus(
            $state,
            GatewayStatus::toCents($data['amount'] ?? null),
            isset($data['currencyCode']) ? (string) $data['currencyCode'] : null,
            $state === GatewayStatus::FAILED ? ($data['errorMessage'] ?? $status) : null,
            $resp,
        );
    }
}
