<?php

namespace App\Services\Billing\Gateways;

use App\Models\BillingPayment;
use App\Services\Billing\GatewayStatus;
use App\Support\Markets;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * pawaPay Merchant API v2 — Mobile Money across Africa via the hosted Payment Page.
 *
 * The payer picks their network (MTN, Orange, Airtel, M-Pesa, Wave…) on pawaPay's page, so we
 * don't need to predict providers. Docs: https://docs.pawapay.io/v2
 *
 * billing_payments.provider_reference = provider_resource_id = our depositId (UUIDv4).
 */
class PawaPayGateway implements PaymentGateway
{
    public function code(): string
    {
        return 'pawapay';
    }

    public function label(): string
    {
        return 'Mobile Money';
    }

    public function description(string $country): string
    {
        return match (strtoupper($country)) {
            'CM', 'CI', 'SN', 'BF', 'BJ' => 'MTN · Orange · Moov · Wave',
            'KE' => 'M-Pesa · Airtel Money',
            'GH' => 'MTN · Telecel · AirtelTigo',
            'UG', 'ZM', 'RW', 'MW' => 'MTN · Airtel Money',
            'TZ' => 'M-Pesa · Airtel · Tigo · Halotel',
            'NG' => 'MTN MoMo · Airtel',
            default => 'Pay from your mobile wallet',
        };
    }

    public function kind(): string
    {
        // Phone is optional for the hosted page; we pass it when given so the page is pre-filled.
        return 'redirect';
    }

    public function isConfigured(): bool
    {
        return (string) config('stackpilot.billing.pawapay_api_token') !== '';
    }

    public function countries(): array
    {
        $list = (array) config('stackpilot.billing.pawapay_countries', []);

        return $list !== [] ? array_map('strtoupper', $list) : (array) config('stackpilot.billing.pawapay_default_countries', []);
    }

    public function currencyFor(string $country): string
    {
        return Markets::currency($country);
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('stackpilot.billing.pawapay_base_url'), '/'))
            ->withToken((string) config('stackpilot.billing.pawapay_api_token'))
            ->acceptJson()
            ->asJson()
            ->timeout(20);
    }

    public function initiate(BillingPayment $payment, array $context): GatewayResult
    {
        $country = (string) $payment->country;
        $depositId = (string) $payment->provider_reference;

        $body = array_filter([
            'depositId' => $depositId,
            'returnUrl' => $context['return_url'],
            'customerMessage' => self::customerMessage((string) ($context['statement'] ?? 'sshship')),
            'amountDetails' => [
                'amount' => self::formatAmount($payment->amountMajor(), (string) $payment->currency),
                'currency' => (string) $payment->currency,
            ],
            'phoneNumber' => $context['phone'] ?? null,
            'language' => Markets::isFrancophone($country) ? 'FR' : 'EN',
            'country' => Markets::alpha3($country),
            'reason' => mb_substr((string) ($context['description'] ?? 'sshship plan'), 0, 50),
            'metadata' => [
                ['paymentId' => (string) $payment->id],
                ['teamId' => (string) $payment->team_id],
            ],
        ], static fn ($v) => $v !== null && $v !== '');

        $res = $this->http()->post('/v2/paymentpage', $body);
        $json = $res->json() ?: [];

        $payment->provider_resource_id = $depositId;
        $payment->provider_payload = $json;
        $payment->save();

        $url = (string) ($json['redirectUrl'] ?? '');
        if (! $res->successful() || $url === '') {
            $reason = (string) ($json['failureReason']['failureMessage'] ?? $json['failureReason']['failureCode'] ?? ('HTTP '.$res->status()));
            throw new GatewayException('Mobile Money is unavailable right now: '.$reason);
        }

        return GatewayResult::redirect($url, $json);
    }

    public function fetchStatus(BillingPayment $payment): GatewayStatus
    {
        $depositId = (string) ($payment->provider_resource_id ?: $payment->provider_reference);
        if ($depositId === '') {
            return new GatewayStatus(GatewayStatus::PENDING);
        }

        $res = $this->http()->get('/v2/deposits/'.rawurlencode($depositId));
        if (! $res->successful()) {
            throw new GatewayException('pawaPay status check failed: HTTP '.$res->status());
        }
        $json = $res->json() ?: [];

        // NOT_FOUND = payer has not finished the payment page yet (the reconcile job expires these).
        if (($json['status'] ?? '') !== 'FOUND' || ! is_array($json['data'] ?? null)) {
            return new GatewayStatus(GatewayStatus::PENDING, raw: $json);
        }

        $data = $json['data'];
        $status = strtoupper((string) ($data['status'] ?? ''));
        $state = match ($status) {
            'COMPLETED' => GatewayStatus::PAID,
            'FAILED' => GatewayStatus::FAILED,
            default => GatewayStatus::PENDING, // ACCEPTED, PROCESSING, IN_RECONCILIATION, unknown
        };

        return new GatewayStatus(
            $state,
            GatewayStatus::toCents($data['amount'] ?? null),
            isset($data['currency']) ? (string) $data['currency'] : null,
            $state === GatewayStatus::FAILED
                ? (string) ($data['failureReason']['failureMessage'] ?? $data['failureReason']['failureCode'] ?? 'Payment failed')
                : null,
            $json,
        );
    }

    /** pawaPay amount format: string, no leading zeros, up to 2 decimals; whole numbers for zero-decimal currencies. */
    public static function formatAmount(float $amount, string $currency): string
    {
        if (Markets::isZeroDecimal($currency)) {
            return (string) (int) round($amount);
        }
        $s = number_format($amount, 2, '.', '');

        return rtrim(rtrim($s, '0'), '.');
    }

    /** 4–22 chars, letters/digits/spaces only. */
    public static function customerMessage(string $text): string
    {
        $clean = trim(preg_replace('/[^A-Za-z0-9 ]+/', ' ', $text) ?? '');
        $clean = preg_replace('/\s+/', ' ', $clean) ?? '';
        $clean = substr($clean, 0, 22);

        return strlen($clean) >= 4 ? $clean : 'sshship plan';
    }
}
