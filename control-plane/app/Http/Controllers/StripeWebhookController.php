<?php

namespace App\Http\Controllers;

use App\Models\BillingPayment;
use App\Models\Team;
use App\Models\VpsOrder;
use App\Jobs\ProvisionContaboVpsJob;
use App\Services\StripePlanMapper;
use App\Services\Billing\BillingService;
use App\Services\Billing\GatewayStatus;
use App\Services\PlanLimits;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Http\Controllers\WebhookController as CashierWebhookController;
use Symfony\Component\HttpFoundation\Response;

class StripeWebhookController extends CashierWebhookController
{
    public function handleCheckoutSessionCompleted(array $payload): \Symfony\Component\HttpFoundation\Response
    {
        $obj = $payload['data']['object'] ?? [];
        $meta = $obj['metadata'] ?? [];
        $orderId = $meta['vps_order_id'] ?? null;

        if (is_string($orderId) && ctype_digit($orderId)) {
            $order = VpsOrder::find((int) $orderId);
            if ($order && $order->status === VpsOrder::STATUS_PENDING_PAYMENT) {
                $customer = $obj['customer'] ?? null;
                $subscription = $obj['subscription'] ?? null;
                $paymentIntent = $obj['payment_intent'] ?? null;

                $order->forceFill([
                    'status' => VpsOrder::STATUS_PAID,
                    'stripe_customer_id' => is_string($customer) ? $customer : $order->stripe_customer_id,
                    'stripe_subscription_id' => is_string($subscription) ? $subscription : $order->stripe_subscription_id,
                    'stripe_payment_intent_id' => is_string($paymentIntent) ? $paymentIntent : $order->stripe_payment_intent_id,
                    'stripe_checkout_session_id' => is_string($obj['id'] ?? null) ? $obj['id'] : $order->stripe_checkout_session_id,
                ])->save();

                // Provisioning is async; safe to retry via idempotent job.
                try {
                    ProvisionContaboVpsJob::dispatch($order->id);
                } catch (\Throwable $e) {
                    Log::warning('vps reseller: failed to dispatch provisioning job', [
                        'order_id' => $order->id,
                        'message' => $e->getMessage(),
                    ]);
                }

                Log::info('vps reseller: order paid (checkout.session.completed)', [
                    'order_id' => $order->id,
                ]);
            }
        }

        // One-time plan purchase (card) via Checkout Session mode=payment
        $teamId = $meta['team_id'] ?? null;
        $plan = (string) ($meta['plan'] ?? '');
        $interval = (string) ($meta['interval'] ?? 'monthly');
        $sessionId = (string) ($obj['id'] ?? '');
        $paid = (string) ($obj['payment_status'] ?? '') === 'paid';
        $mode = (string) ($obj['mode'] ?? '');

        if ($sessionId !== '' && $mode === 'payment' && $paid && is_string($teamId) && ctype_digit($teamId) && in_array($plan, PlanLimits::PLANS, true) && $plan !== 'free') {
            // Payload authenticity is guaranteed by Cashier's signature check.
            $payment = null;
            $paymentId = $meta['billing_payment_id'] ?? null;
            if (is_string($paymentId) && ctype_digit($paymentId)) {
                $payment = BillingPayment::query()->where('id', (int) $paymentId)->where('provider', 'stripe')->first();
            }
            $payment ??= BillingPayment::query()
                ->where('provider', 'stripe')
                ->where('provider_resource_id', $sessionId)
                ->first();

            // Sessions created before payment rows existed for cards (legacy in-flight checkouts).
            if (! $payment && ($team = Team::find((int) $teamId))) {
                $payment = BillingPayment::query()->create([
                    'team_id' => $team->id,
                    'user_id' => $team->owner_id,
                    'provider' => 'stripe',
                    'provider_resource_id' => $sessionId,
                    'provider_reference' => 'stripe_'.$sessionId,
                    'status' => BillingPayment::STATUS_PENDING,
                    'currency' => strtoupper((string) ($obj['currency'] ?? 'USD')),
                    'amount_cents' => (int) ($obj['amount_total'] ?? 0),
                    'plan_code' => $plan,
                    'interval' => in_array($interval, ['monthly', 'yearly'], true) ? $interval : 'monthly',
                ]);
            }

            if ($payment && (int) $payment->team_id === (int) $teamId) {
                app(BillingService::class)->applyGatewayStatus($payment, new GatewayStatus(
                    GatewayStatus::PAID,
                    (int) ($obj['amount_total'] ?? 0),
                    strtoupper((string) ($obj['currency'] ?? 'USD')),
                    raw: $payload,
                ));
                Log::info('sshship: stripe checkout.session.completed processed', [
                    'team_id' => $payment->team_id,
                    'payment_id' => $payment->id,
                    'session_id' => $sessionId,
                ]);
            }
        }

        // Cashier doesn't implement a default handler for this event.
        return new Response('OK', 200);
    }

    public function handleCustomerSubscriptionCreated(array $payload): \Symfony\Component\HttpFoundation\Response
    {
        $this->syncPlan($payload);

        return parent::handleCustomerSubscriptionCreated($payload);
    }

    public function handleCustomerSubscriptionUpdated(array $payload): \Symfony\Component\HttpFoundation\Response
    {
        $this->syncPlan($payload);

        return parent::handleCustomerSubscriptionUpdated($payload);
    }

    public function handleCustomerSubscriptionDeleted(array $payload): \Symfony\Component\HttpFoundation\Response
    {
        $stripeId = $payload['data']['object']['customer'] ?? null;
        if ($stripeId) {
            $team = Team::where('stripe_id', $stripeId)->first();
            if ($team) {
                $team->update(['plan' => 'free', 'plan_expires_at' => null]);
                Log::info('sshship: team plan → free', ['team_id' => $team->id]);
            }
        }

        return parent::handleCustomerSubscriptionDeleted($payload);
    }

    private function syncPlan(array $payload): void
    {
        $data     = $payload['data']['object'] ?? [];
        $stripeId = $data['customer'] ?? null;
        $status   = $data['status'] ?? '';
        $priceId  = $data['items']['data'][0]['price']['id'] ?? null;
        if (! $stripeId || ! $priceId) {
            return;
        }
        if (! in_array($status, ['active', 'trialing'], true)) {
            return;
        }

        $plan = StripePlanMapper::planFromPriceId($priceId);
        if (! $plan) {
            Log::warning('sshship: unknown Stripe price', ['price_id' => $priceId]);

            return;
        }

        $team = Team::where('stripe_id', $stripeId)->first();
        if (! $team && ! empty($data['metadata']['team_id'])) {
            $team = Team::find($data['metadata']['team_id']);
            if ($team && ! $team->stripe_id) {
                $team->forceFill(['stripe_id' => $stripeId])->save();
            }
        }
        if (! $team) {
            return;
        }

        $expiresAt = ! empty($data['current_period_end'])
            ? \Carbon\Carbon::createFromTimestamp($data['current_period_end'])
            : null;
        $team->update(['plan' => $plan, 'plan_expires_at' => $expiresAt]);
        Log::info('sshship: team plan synced (webhook)', ['team_id' => $team->id, 'plan' => $plan]);
    }
}
