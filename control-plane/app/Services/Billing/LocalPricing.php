<?php

namespace App\Services\Billing;

use App\Models\FxRate;
use App\Models\PlanPrice;
use App\Support\Markets;

/**
 * Turns a USD plan price into a stable local-currency charge.
 *
 * 1. A fixed price from config('stackpilot.billing.local_prices') wins (e.g. 3,000 XAF),
 *    so customers see the same number every month.
 * 2. Otherwise USD × FX rate, rounded up to a "clean" step (3,000 not 2,937).
 *    FX older than fx_max_age_hours is refused rather than charging a stale amount.
 */
class LocalPricing
{
    /**
     * @return array{amount: float, currency: string, source: string}|null null when no reliable price exists
     */
    public function quote(PlanPrice $price, string $currency, string $planCode): ?array
    {
        $currency = strtoupper($currency);
        $interval = (string) $price->interval;

        $fixed = config("stackpilot.billing.local_prices.{$currency}.{$planCode}.{$interval}");
        if (is_numeric($fixed) && (float) $fixed > 0) {
            return ['amount' => (float) $fixed, 'currency' => $currency, 'source' => 'fixed'];
        }

        $usd = ((int) $price->usd_cents) / 100;
        if ($currency === 'USD') {
            return ['amount' => round($usd, 2), 'currency' => 'USD', 'source' => 'base'];
        }

        $rate = $this->rate($currency);
        if ($rate === null) {
            return null;
        }

        return [
            'amount' => self::roundClean($usd * $rate, $currency),
            'currency' => $currency,
            'source' => 'fx',
        ];
    }

    public function rate(string $currency): ?float
    {
        /** @var FxRate|null $fx */
        $fx = FxRate::query()->where('base', 'USD')->where('quote', strtoupper($currency))->first();
        if (! $fx || (float) $fx->rate <= 0) {
            return null;
        }
        $maxAge = (int) config('stackpilot.billing.fx_max_age_hours', 72);
        if ($maxAge > 0 && (! $fx->fetched_at || $fx->fetched_at->lt(now()->subHours($maxAge)))) {
            return null;
        }

        return (float) $fx->rate;
    }

    /** Round up to a price a person would expect to see in that currency. */
    public static function roundClean(float $amount, string $currency): float
    {
        if ($amount <= 0) {
            return 0.0;
        }
        if (Markets::isZeroDecimal($currency) || $amount >= 1000) {
            $step = match (true) {
                $amount < 1_000 => 50,
                $amount < 10_000 => 100,
                $amount < 100_000 => 500,
                default => 1_000,
            };

            return (float) (ceil($amount / $step) * $step);
        }
        if ($amount >= 10) {
            return (float) ceil($amount);
        }

        return ceil($amount * 100) / 100;
    }
}
