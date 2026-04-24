<?php

namespace App\Http\Controllers;

use App\Models\BillingPayment;
use App\Services\Billing\BillingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TranzakWebhookController extends Controller
{
    public function handle(Request $request, BillingService $billing)
    {
        $authKey = (string) ($request->input('authKey') ?? '');
        $expected = (string) config('stackpilot.billing.tranzak_webhook_auth_key', '');
        if ($expected !== '' && ! hash_equals($expected, $authKey)) {
            Log::warning('tranzak webhook authKey mismatch', [
                'ip' => $request->ip(),
            ]);

            // Still 200 to avoid retries; we'll reconcile later.
            return response('ok', 200);
        }

        $eventType = (string) ($request->input('eventType') ?? '');
        if ($eventType !== 'REQUEST.COMPLETED') {
            return response('ok', 200);
        }

        $resourceId = (string) ($request->input('resourceId') ?? '');
        $resource = $request->input('resource');
        if ($resourceId === '' || ! is_array($resource)) {
            return response('ok', 200);
        }

        $status = strtoupper((string) ($resource['status'] ?? ''));
        $mchRef = (string) ($resource['mchTransactionRef'] ?? '');

        $payment = BillingPayment::query()
            ->where('provider', 'tranzak')
            ->where(function ($q) use ($resourceId, $mchRef) {
                $q->where('provider_resource_id', $resourceId);
                if ($mchRef !== '') {
                    $q->orWhere('provider_reference', $mchRef);
                }
            })
            ->latest('id')
            ->first();

        if (! $payment) {
            Log::info('tranzak webhook: payment not found', [
                'resourceId' => $resourceId,
                'mchRef' => $mchRef,
            ]);
            return response('ok', 200);
        }

        $payment->provider_payload = $request->all();

        if (in_array($status, ['SUCCESSFUL', 'SUCCESS'], true)) {
            if ($payment->status !== 'paid') {
                $payment->status = 'paid';
                $payment->paid_at = now();
                $payment->save();
                $billing->applySuccessfulPayment($payment);
            }
        } elseif (in_array($status, ['FAILED', 'CANCELLED', 'CANCELED', 'VOIDED', 'EXPIRED'], true)) {
            if ($payment->status !== 'paid') {
                $payment->status = 'failed';
                $payment->save();
            }
        } else {
            if ($payment->status === 'initiated') {
                $payment->status = 'pending';
                $payment->save();
            }
        }

        return response('ok', 200);
    }
}

