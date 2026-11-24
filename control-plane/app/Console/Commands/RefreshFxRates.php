<?php

namespace App\Console\Commands;

use App\Models\FxRate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class RefreshFxRates extends Command
{
    protected $signature = 'billing:fx-refresh';
    protected $description = 'Refresh cached FX rates for plan display (USD→EUR/GBP/XAF).';

    public function handle(): int
    {
        $url = (string) config('stackpilot.billing.fx_usd_url', '');
        if ($url === '') {
            $this->error('FX_USD_URL is not configured.');
            return self::FAILURE;
        }

        $res = Http::timeout(15)->acceptJson()->get($url);

        if (! $res->ok()) {
            $this->error('FX fetch failed: ' . $res->status());
            return self::FAILURE;
        }

        $json = $res->json() ?: [];
        // open.er-api.com => { "rates": { "EUR": ..., "GBP": ... } }
        $rates = $json['rates'] ?? null;
        if (! is_array($rates)) {
            $this->error('FX fetch returned invalid payload.');
            return self::FAILURE;
        }

        $eur = isset($rates['EUR']) ? (float) $rates['EUR'] : 0.0;
        if ($eur <= 0) {
            $this->error('FX fetch missing EUR rate.');
            return self::FAILURE;
        }

        $out = [];
        foreach (\App\Support\Markets::currencies() as $code) {
            if ($code === 'USD') {
                continue;
            }
            $rate = isset($rates[$code]) ? (float) $rates[$code] : 0.0;
            if ($rate > 0) {
                $out[$code] = $rate;
            }
        }
        // CFA francs are pegged to EUR: 1 EUR = 655.957 XAF/XOF. Use the peg, not market noise.
        $out['XAF'] = $eur * 655.957;
        $out['XOF'] = $eur * 655.957;

        $now = now();
        foreach ($out as $quote => $rate) {
            FxRate::query()->updateOrCreate(
                ['base' => 'USD', 'quote' => $quote],
                ['rate' => $rate, 'fetched_at' => $now],
            );
        }

        $this->info('FX rates updated: '.count($out).' currencies.');
        return self::SUCCESS;
    }
}

