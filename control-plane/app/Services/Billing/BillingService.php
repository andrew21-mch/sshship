<?php

namespace App\Services\Billing;

use App\Models\BillingPayment;
use App\Models\Team;
use Carbon\CarbonImmutable;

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
    }
}

