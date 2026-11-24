<?php

namespace App\Http\Controllers;

use App\Models\BillingPayment;
use App\Services\Billing\BillingService;
use App\Services\Billing\Gateways\DLocalGateway;
use App\Services\Billing\Gateways\GatewayRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Inbound payment notifications for Tranzak, pawaPay and dLocal.
 *
 * The body is only used to FIND our payment row. Its status is never trusted: we always ask the
 * provider's API (GatewayStatus) and verify amount/currency before markPaid(). A forged webhook can
 * therefore at most trigger a status lookup.
 */
class PaymentWebhookController extends Controller
{
    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly BillingService $billing,
    ) {
    }

    public function tranzak(Request $request)
    {
        $expected = (string) config('stackpilot.billing.tranzak_webhook_auth_key', '');
        $authKey = (string) $request->input('authKey', '');
        if ($expected === '' || ! hash_equals($expected, $authKey)) {
            Log::warning('tranzak webhook rejected: authKey missing or mismatched', ['ip' => $request->ip()]);

            return response('unauthorized', 401);
        }

        $resourceId = (string) $request->input('resourceId', '');
        $mchRef = (string) data_get($request->input('resource'), 'mchTransactionRef', '');

        $payment = $this->find('tranzak', resourceId: $resourceId, reference: $mchRef);

        return $this->reconcile($payment, 'tranzak');
    }

    public function pawapay(Request $request)
    {
        $depositId = (string) $request->input('depositId', '');
        $payment = $this->find('pawapay', resourceId: $depositId, reference: $depositId);

        return $this->reconcile($payment, 'pawapay');
    }

    public function dlocal(Request $request, DLocalGateway $dlocal)
    {
        $signed = $dlocal->verifyNotification(
            (string) $request->header('Authorization', ''),
            (string) $request->header('X-Date', ''),
            $request->getContent(),
        );
        if (! $signed) {
            // Still safe to proceed: status comes from dLocal's API, not this body.
            Log::notice('dlocal notification signature not verified; reconciling via API', ['ip' => $request->ip()]);
        }

        $payment = $this->find(
            'dlocal',
            resourceId: (string) $request->input('id', ''),
            reference: (string) $request->input('order_id', ''),
        );

        return $this->reconcile($payment, 'dlocal');
    }

    private function find(string $provider, string $resourceId, string $reference): ?BillingPayment
    {
        if ($resourceId === '' && $reference === '') {
            return null;
        }

        return BillingPayment::query()
            ->where('provider', $provider)
            ->where(function ($q) use ($resourceId, $reference) {
                if ($resourceId !== '') {
                    $q->orWhere('provider_resource_id', $resourceId);
                }
                if ($reference !== '') {
                    $q->orWhere('provider_reference', $reference);
                }
            })
            ->latest('id')
            ->first();
    }

    private function reconcile(?BillingPayment $payment, string $provider)
    {
        if (! $payment) {
            Log::info("{$provider} webhook: payment not found");

            return response('ok', 200);
        }
        if (! $payment->isOpen()) {
            return response('ok', 200);
        }

        $gateway = $this->gateways->get($provider);
        if (! $gateway || ! $gateway->isConfigured()) {
            return response('ok', 200);
        }

        try {
            $this->billing->applyGatewayStatus($payment, $gateway->fetchStatus($payment));
        } catch (\Throwable $e) {
            // Non-2xx makes the provider retry; the reconcile job is the backstop either way.
            Log::warning("{$provider} webhook: status lookup failed", ['payment_id' => $payment->id, 'error' => $e->getMessage()]);

            return response('retry', 503);
        }

        return response('ok', 200);
    }
}
