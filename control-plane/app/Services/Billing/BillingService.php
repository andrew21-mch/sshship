<?php

namespace App\Services\Billing;

use App\Mail\BillingPaymentReceiptMail;
use App\Models\BillingPayment;
use App\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * The only place a payment turns into plan time.
 *
 * Every path (checkout response, success page, webhooks, reconcile jobs) calls markPaid().
 * It locks the payment row and uses plan_applied_at as an idempotency marker, so concurrent
 * or repeated confirmations of the same payment extend the plan exactly once.
 */
class BillingService
{
    /**
     * Mark a payment paid and extend the team plan. Returns true only for the call that applied it.
     *
     * @param  array<string,mixed>|null  $providerPayload
     */
    public function markPaid(BillingPayment $payment, ?array $providerPayload = null): bool
    {
        $applied = DB::transaction(function () use ($payment, $providerPayload): bool {
            /** @var BillingPayment|null $locked */
            $locked = BillingPayment::query()->whereKey($payment->getKey())->lockForUpdate()->first();
            if (! $locked || $locked->plan_applied_at !== null) {
                return false;
            }

            $now = CarbonImmutable::now();
            $locked->status = BillingPayment::STATUS_PAID;
            $locked->failure_reason = null;
            $locked->paid_at ??= $now;
            $locked->plan_applied_at = $now;
            if ($providerPayload !== null) {
                $locked->provider_payload = $providerPayload;
            }
            $locked->save();

            $this->extendPlan($locked, $now);
            $payment->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($applied) {
            $this->sendReceipt($payment);
        }

        return $applied;
    }

    /**
     * Mark a payment failed unless it was already paid.
     *
     * @param  array<string,mixed>|null  $providerPayload
     */
    public function markFailed(BillingPayment $payment, ?string $reason = null, ?array $providerPayload = null): void
    {
        DB::transaction(function () use ($payment, $reason, $providerPayload): void {
            $locked = BillingPayment::query()->whereKey($payment->getKey())->lockForUpdate()->first();
            if (! $locked || $locked->status === BillingPayment::STATUS_PAID) {
                return;
            }
            $locked->status = BillingPayment::STATUS_FAILED;
            $locked->failure_reason = $reason !== null ? mb_substr($reason, 0, 250) : $locked->failure_reason;
            if ($providerPayload !== null) {
                $locked->provider_payload = $providerPayload;
            }
            $locked->save();
            $payment->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Apply a status reported by a gateway's own API (never trust a webhook body directly).
     * Verifies amount + currency before granting plan time.
     */
    public function applyGatewayStatus(BillingPayment $payment, GatewayStatus $status): void
    {
        if ($status->state === GatewayStatus::PAID) {
            if (! $status->matchesAmount($payment)) {
                Log::error('billing: paid amount mismatch, not applying plan', [
                    'payment_id' => $payment->id,
                    'provider' => $payment->provider,
                    'expected' => [$payment->amount_cents, $payment->currency],
                    'reported' => [$status->amountCents, $status->currency],
                ]);
                $this->markFailed($payment, 'Amount mismatch reported by provider.', $status->raw);

                return;
            }
            $this->markPaid($payment, $status->raw);

            return;
        }

        if ($status->state === GatewayStatus::FAILED) {
            $this->markFailed($payment, $status->failureReason, $status->raw);

            return;
        }

        if ($payment->status === BillingPayment::STATUS_INITIATED) {
            $payment->status = BillingPayment::STATUS_PENDING;
        }
        if ($status->raw !== null) {
            $payment->provider_payload = $status->raw;
        }
        $payment->save();
    }

    /**
     * @deprecated Use markPaid(). Kept for callers outside this namespace.
     */
    public function applySuccessfulPayment(BillingPayment $payment): void
    {
        $this->markPaid($payment);
    }

    private function extendPlan(BillingPayment $payment, CarbonImmutable $now): void
    {
        if ($payment->plan_code === 'free') {
            return;
        }

        /** @var Team|null $team */
        $team = Team::query()->whereKey($payment->team_id)->lockForUpdate()->first();
        if (! $team) {
            return;
        }

        // Remaining paid time carries over (same behaviour as before this refactor).
        $base = $team->plan_expires_at && $team->plan_expires_at->isFuture()
            ? CarbonImmutable::parse($team->plan_expires_at)
            : $now;

        $newExpiry = match ($payment->interval) {
            'yearly' => $base->addYear(),
            default => $base->addMonth(),
        };

        $team->forceFill([
            'plan' => $payment->plan_code,
            'plan_expires_at' => $newExpiry,
            'plan_grace_ends_at' => null,
        ])->save();
    }

    private function sendReceipt(BillingPayment $payment): void
    {
        $team = Team::query()->find($payment->team_id);
        $email = $team?->owner?->email;
        if (! is_string($email) || $email === '') {
            return;
        }

        try {
            Mail::to($email)->locale($team->owner?->preferredLocale() ?? config('app.locale'))->send(new BillingPaymentReceiptMail($team, $payment, $team->owner?->name));
        } catch (\Throwable $e) {
            Log::warning('Payment receipt email failed', [
                'payment_id' => $payment->id,
                'team_id' => $team->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
