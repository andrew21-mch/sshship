<?php

namespace App\Services\Billing\Gateways;

use App\Models\BillingPayment;
use App\Services\Billing\GatewayStatus;
use App\Support\Markets;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * dLocal Payins API (v2.1) — hosted redirect checkout: local cards, bank transfer, wallets.
 * Docs: https://docs.dlocal.com/reference/payins-security
 *
 * billing_payments.provider_reference = our order_id, provider_resource_id = dLocal payment id.
 */
class DLocalGateway implements PaymentGateway
{
    public function code(): string
    {
        return 'dlocal';
    }

    public function label(): string
    {
        return 'Local card or bank';
    }

    public function description(string $country): string
    {
        return match (strtoupper($country)) {
            'NG' => 'Verve · Mastercard · Visa · bank transfer',
            'KE' => 'Cards · M-Pesa',
            'ZA' => 'Cards · EFT',
            'EG' => 'Meeza · cards · Fawry',
            default => 'Local cards and payment methods',
        };
    }

    public function kind(): string
    {
        return 'redirect';
    }

    public function isConfigured(): bool
    {
        return $this->login() !== '' && $this->transKey() !== '' && $this->secret() !== '';
    }

    public function countries(): array
    {
        $list = (array) config('stackpilot.billing.dlocal_countries', []);

        return $list !== [] ? array_map('strtoupper', $list) : (array) config('stackpilot.billing.dlocal_default_countries', []);
    }

    public function currencyFor(string $country): string
    {
        return Markets::currency($country);
    }

    public function initiate(BillingPayment $payment, array $context): GatewayResult
    {
        $payer = array_filter([
            'name' => (string) ($context['name'] ?? 'Customer'),
            'email' => (string) ($context['email'] ?? ''),
            'phone' => $context['phone'] ?? null,
            'document' => $context['document'] ?? null, // only some countries require it
            'user_reference' => (string) $payment->team_id,
        ], static fn ($v) => $v !== null && $v !== '');

        $body = [
            'amount' => round($payment->amountMajor(), 2),
            'currency' => (string) $payment->currency,
            'country' => strtoupper((string) $payment->country),
            'payment_method_flow' => 'REDIRECT',
            'payer' => $payer,
            'order_id' => (string) $payment->provider_reference,
            'description' => mb_substr((string) ($context['description'] ?? 'sshship plan'), 0, 200),
            'notification_url' => $context['callback_url'],
            'callback_url' => $context['return_url'],
        ];

        $res = $this->request('POST', '/payments', $body, (string) $payment->provider_reference);
        $json = $res->json() ?: [];

        $id = (string) ($json['id'] ?? '');
        if ($id !== '') {
            $payment->provider_resource_id = $id;
        }
        $payment->provider_payload = $json;
        $payment->save();

        $url = (string) ($json['redirect_url'] ?? '');
        if (! $res->successful() || $url === '') {
            $msg = (string) ($json['message'] ?? $json['status_detail'] ?? ('HTTP '.$res->status()));
            throw new GatewayException('Card / bank payment is unavailable right now: '.$msg);
        }

        return GatewayResult::redirect($url, $json);
    }

    public function fetchStatus(BillingPayment $payment): GatewayStatus
    {
        $id = (string) $payment->provider_resource_id;
        if ($id === '') {
            return new GatewayStatus(GatewayStatus::PENDING);
        }

        $res = $this->request('GET', '/payments/'.rawurlencode($id));
        if (! $res->successful()) {
            throw new GatewayException('dLocal status check failed: HTTP '.$res->status());
        }
        $json = $res->json() ?: [];

        if (($json['order_id'] ?? null) !== null && (string) $json['order_id'] !== (string) $payment->provider_reference) {
            return new GatewayStatus(GatewayStatus::FAILED, failureReason: 'Reference mismatch.', raw: $json);
        }

        $status = strtoupper((string) ($json['status'] ?? ''));
        $state = match ($status) {
            'PAID' => GatewayStatus::PAID,
            'REJECTED', 'CANCELLED', 'EXPIRED' => GatewayStatus::FAILED,
            default => GatewayStatus::PENDING, // PENDING, AUTHORIZED, VERIFIED
        };

        return new GatewayStatus(
            $state,
            GatewayStatus::toCents($json['amount'] ?? null),
            isset($json['currency']) ? (string) $json['currency'] : null,
            $state === GatewayStatus::FAILED ? (string) ($json['status_detail'] ?? $status) : null,
            $json,
        );
    }

    /** Verify an incoming notification's Authorization header (V2-HMAC-SHA256). */
    public function verifyNotification(string $authorization, string $xDate, string $rawBody): bool
    {
        if (! $this->isConfigured() || $authorization === '' || $xDate === '') {
            return false;
        }
        if (! preg_match('/Signature:\s*([a-f0-9]{64})/i', $authorization, $m)) {
            return false;
        }

        return hash_equals($this->sign($xDate, $rawBody), strtolower($m[1]));
    }

    /**
     * @param  array<string,mixed>|null  $body
     */
    private function request(string $method, string $path, ?array $body = null, ?string $idempotencyKey = null): Response
    {
        $raw = $body === null ? '' : (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $date = gmdate('Y-m-d\TH:i:s.v\Z');

        $headers = [
            'X-Date' => $date,
            'X-Login' => $this->login(),
            'X-Trans-Key' => $this->transKey(),
            'X-Version' => '2.1',
            'User-Agent' => 'sshship / 1.0',
            'Authorization' => 'V2-HMAC-SHA256, Signature: '.$this->sign($date, $raw),
        ];
        if ($idempotencyKey !== null) {
            $headers['X-Idempotency-Key'] = substr($idempotencyKey, 0, 42);
        }

        $req = Http::baseUrl(rtrim((string) config('stackpilot.billing.dlocal_base_url'), '/'))
            ->withHeaders($headers)
            ->acceptJson()
            ->timeout(25);

        // Send the exact bytes we signed.
        return $method === 'GET'
            ? $req->get($path)
            : $req->withBody($raw, 'application/json')->send($method, $path);
    }

    private function sign(string $date, string $rawBody): string
    {
        return hash_hmac('sha256', $this->login().$date.$rawBody, $this->secret());
    }

    private function login(): string
    {
        return (string) config('stackpilot.billing.dlocal_login', '');
    }

    private function transKey(): string
    {
        return (string) config('stackpilot.billing.dlocal_trans_key', '');
    }

    private function secret(): string
    {
        return (string) config('stackpilot.billing.dlocal_secret_key', '');
    }
}
