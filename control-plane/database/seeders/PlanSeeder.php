<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\PlanPrice;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        // Source of truth: control-plane/resources/views/marketing/pricing.blade.php
        // Pricing is stored as USD cents. Yearly is stored as the total billed amount for the year.
        $plans = [
            ['code' => 'free', 'name' => 'Free', 'sort_order' => 0, 'active' => true, 'prices' => []],
            ['code' => 'starter', 'name' => 'Starter', 'sort_order' => 10, 'active' => true, 'prices' => [
                // $5/mo, $48/yr
                ['interval' => 'monthly', 'usd_cents' => 500],
                ['interval' => 'yearly',  'usd_cents' => 4800, 'usd_cents_before_discount' => 500 * 12],
            ]],
            ['code' => 'pro', 'name' => 'Pro', 'sort_order' => 20, 'active' => true, 'prices' => [
                // $12/mo, $108/yr
                ['interval' => 'monthly', 'usd_cents' => 1200],
                ['interval' => 'yearly',  'usd_cents' => 10800, 'usd_cents_before_discount' => 1200 * 12],
            ]],
            ['code' => 'business', 'name' => 'Business', 'sort_order' => 30, 'active' => true, 'prices' => [
                // $24/mo, $228/yr
                ['interval' => 'monthly', 'usd_cents' => 2400],
                ['interval' => 'yearly',  'usd_cents' => 22800, 'usd_cents_before_discount' => 2400 * 12],
            ]],
        ];

        foreach ($plans as $p) {
            $plan = Plan::query()->updateOrCreate(
                ['code' => $p['code']],
                ['name' => $p['name'], 'sort_order' => $p['sort_order'], 'is_active' => (bool) $p['active']],
            );

            foreach ($p['prices'] as $price) {
                PlanPrice::query()->updateOrCreate(
                    ['plan_id' => $plan->id, 'interval' => $price['interval']],
                    [
                        'usd_cents' => $price['usd_cents'],
                        'usd_cents_before_discount' => $price['usd_cents_before_discount'] ?? null,
                        'is_active' => true,
                    ],
                );
            }
        }
    }
}

