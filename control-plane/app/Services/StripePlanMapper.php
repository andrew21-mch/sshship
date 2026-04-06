<?php

namespace App\Services;

class StripePlanMapper
{
    public static function planFromPriceId(?string $priceId): ?string
    {
        if (! $priceId || ! str_starts_with($priceId, 'price_')) {
            return null;
        }

        $priceId = trim($priceId);

        foreach (self::pairs() as $pid => $plan) {
            if ($pid === $priceId) {
                return $plan;
            }
        }

        return null;
    }

    /** @return array<string, string> */
    public static function pairs(): array
    {
        $raw = [
            trim((string) config('stackpilot.billing.stripe_price_starter_monthly'))  => 'starter',
            trim((string) config('stackpilot.billing.stripe_price_starter_yearly'))   => 'starter',
            trim((string) config('stackpilot.billing.stripe_price_pro_monthly'))      => 'pro',
            trim((string) config('stackpilot.billing.stripe_price_pro_yearly'))       => 'pro',
            trim((string) config('stackpilot.billing.stripe_price_business_monthly')) => 'business',
            trim((string) config('stackpilot.billing.stripe_price_business_yearly'))  => 'business',
        ];

        // array_filter USE_BOTH: (value, key) = (plan, price_id)
        return array_filter(
            $raw,
            fn (string $plan, string $priceId) => $priceId !== '' && str_starts_with($priceId, 'price_'),
            ARRAY_FILTER_USE_BOTH
        );
    }
}
