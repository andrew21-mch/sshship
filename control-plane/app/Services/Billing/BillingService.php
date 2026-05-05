<?php

namespace App\Services\Billing;

use App\Mail\BillingPaymentReceiptMail;
use App\Models\BillingPayment;
use App\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class BillingService
{
    public function applySuccessfulPayment(BillingPayment $payment): void
    {
        $team = Team::query()->find($payment->team_id);
        if (! $team) {
            return;
        }

        $plan = $payment->plan_code;
        if ($plan === 'free') {
            return;
        }

        $now = CarbonImmutable::now();
        $base = $team->plan_expires_at && $team->plan_expires_at->isFuture()
            ? CarbonImmutable::parse($team->plan_expires_at)
            : $now;

        $newExpiry = match ($payment->interval) {
            'yearly' => $base->addYear(),
            default => $base->addMonth(),
        };

        $team->update([
            'plan' => $plan,
            'plan_expires_at' => $newExpiry,
        ]);

        // Email receipt (best-effort; non-fatal).
        $email = $team->owner?->email;
        if (is_string($email) && $email !== '') {
            try {
                Mail::to($email)->send(new BillingPaymentReceiptMail($team, $payment, $team->owner?->name));
            } catch (\Throwable $e) {
                Log::warning('Payment receipt email failed', [
                    'payment_id' => $payment->id,
                    'team_id' => $team->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}

