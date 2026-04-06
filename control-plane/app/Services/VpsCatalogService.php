<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class VpsCatalogService
{
    /**
     * @return array{generated_at: string, providers: list<array<string, mixed>>}
     */
    public function getCatalog(): array
    {
        $ttl = max(60, (int) config('vps_catalog.cache_ttl_seconds', 3600));

        return Cache::remember('vps_marketing_catalog_v2', $ttl, fn (): array => $this->buildCatalog());
    }

    /**
     * @return array{generated_at: string, providers: list<array<string, mixed>>}
     */
    private function buildCatalog(): array
    {
        $providers = [
            $this->contaboSection(),
            $this->hetznerSection(),
        ];

        if (config('vps_catalog.digitalocean.enabled')) {
            $providers[] = $this->digitalOceanSection();
        }

        return [
            'generated_at' => now()->toIso8601String(),
            'providers'    => $providers,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contaboSection(): array
    {
        $cfg = config('vps_catalog.contabo');

        $base = [
            'id'           => 'contabo',
            'name'         => 'Contabo',
            'signup_url'   => $cfg['signup_url'],
            'api_docs_url' => $cfg['api_docs_url'],
            'extra_url'    => $cfg['product_page'] ?? null,
        ];

        $fallback = $cfg['fallback_plans'] ?? [];
        if (! is_array($fallback)) {
            $fallback = [];
        }

        $scrapeOn = (bool) ($cfg['scrape_enabled'] ?? false);
        $scrapeUrl = is_string($cfg['scrape_url'] ?? null) ? (string) $cfg['scrape_url'] : '';
        if ($scrapeOn && $scrapeUrl !== '') {
            try {
                $res = Http::timeout(20)
                    ->withHeaders([
                        // Contabo blocks some default HTTP clients; a normal UA avoids 403.
                        'User-Agent'      => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120 Safari/537.36',
                        'Accept-Language' => 'en-US,en;q=0.9',
                    ])
                    ->accept('*/*')
                    ->get($scrapeUrl);
                if ($res->successful()) {
                    $plans = $this->parseContaboPricingPage($res->body());
                    if (count($plans) >= 3) {
                        return $base + [
                            'pricing_note' => (string) ($cfg['pricing_note'] ?? ''),
                            'plans'        => $plans,
                        ];
                    }
                }
            } catch (\Throwable) {
                // fall through to static
            }
        }

        return $base + [
            'pricing_note' => (string) ($cfg['pricing_note'] ?? ''),
            'plans'        => $fallback,
        ];
    }

    /**
     * Parses `https://contabo.com/en/product-list/` (or similar) and extracts plan rows.
     *
     * @return list<array{name: string, vcpu: int, ram_gb: float|int, disk: string, price: string, price_note: string}>
     */
    private function parseContaboPricingPage(string $body): array
    {
        $text = html_entity_decode(strip_tags($body));
        $lines = preg_split("/\\r\\n|\\n|\\r/", $text);
        if (! is_array($lines)) {
            return [];
        }

        $rows = [];
        $clean = [];
        foreach ($lines as $l) {
            $t = trim(preg_replace('/\\s+/', ' ', (string) $l));
            if ($t !== '') {
                $clean[] = $t;
            }
        }

        $isPlanName = fn (string $s): bool => (bool) preg_match('/^(Cloud VPS \\d+|Storage VPS \\d+|Cloud VDS (S|M|L|XL|XXL))$/', $s);
        $parseNum = fn (string $s): float => (float) preg_replace('/[^0-9.]/', '', $s);

        $idx = function (string $needle) use ($clean): ?int {
            foreach ($clean as $i => $s) {
                if (strcasecmp($s, $needle) === 0) {
                    return $i;
                }
            }
            return null;
        };

        $sections = [
            ['Virtual Private Servers', 'Storage VPS'],
            ['Storage VPS', 'Virtual Dedicated Servers'],
            ['Virtual Dedicated Servers', 'Dedicated Servers'],
        ];

        foreach ($sections as [$startLabel, $endLabel]) {
            $start = $idx($startLabel);
            if ($start === null) {
                continue;
            }
            $end = $idx($endLabel);
            if ($end === null || $end <= $start) {
                $end = min($start + 400, count($clean));
            }
            $slice = array_slice($clean, $start, $end - $start);

            for ($i = 0; $i < count($slice); $i++) {
                $name = $slice[$i];
                if (! $isPlanName($name)) {
                    continue;
                }

                $vcpu = 0;
                $ram = 0.0;
                $disk = '—';
                $price = null;

                // Look ahead a window; within a section, the fields appear near each other.
                $pendingEuro = null;
                for ($j = $i + 1; $j < min($i + 60, count($slice)); $j++) {
                    $s = $slice[$j];
                    if ($isPlanName($s)) {
                        break;
                    }
                    if (preg_match('/^for a\\b/i', $s)) {
                        break;
                    }
                    if ($vcpu === 0 && preg_match('/\\bvCPU\\b/i', $s)) {
                        $vcpu = (int) $parseNum($s);
                    }
                    if ($ram === 0.0 && preg_match('/\\bGB RAM\\b/i', $s)) {
                        $ram = $parseNum($s);
                    }
                    if ($disk === '—' && preg_match('/\\bGB\\b.*\\b(NVMe|SSD)\\b/i', $s)) {
                        $disk = $s;
                        $next = $slice[$j + 1] ?? null;
                        if (is_string($next) && preg_match('/^or\\s+\\d+\\s*GB\\b/i', $next)) {
                            $disk .= ' ' . $next;
                        }
                    }
                    if ($price === null && preg_match('/^€\\s*\\d+(?:\\.\\d+)?$/', $s)) {
                        $pendingEuro = $s;
                        continue;
                    }
                    if ($price === null && $pendingEuro !== null && preg_match('/^\\/\\s*month$/i', $s)) {
                        $m = [];
                        if (preg_match('/^€\\s*(\\d+(?:\\.\\d+)?)/', $pendingEuro, $m) === 1) {
                            $price = '€' . $m[1];
                        }
                        $pendingEuro = null;
                    } elseif ($pendingEuro !== null && ! preg_match('/^\\/\\s*month$/i', $s)) {
                        $pendingEuro = null;
                    }
                }

                if ($price === null) {
                    continue;
                }

                $rows[] = [
                    'name'       => $name,
                    'vcpu'       => $vcpu,
                    'ram_gb'     => $ram == 0.0 ? 0 : ($ram == (int) $ram ? (int) $ram : $ram),
                    'disk'       => $disk,
                    'price'      => $price,
                    'price_note' => '/mo',
                ];
            }
        }

        // Keep the section focused on VPS/VDS tiers (and avoid duplicated entries lower on the page).
        $unique = [];
        foreach ($rows as $r) {
            $key = $r['name'];
            if (! isset($unique[$key])) {
                $unique[$key] = $r;
                continue;
            }

            // Prefer the record with more detail.
            $cur = $unique[$key];
            $curScore = ((int) ($cur['vcpu'] ?? 0) > 0 ? 1 : 0)
                + ((float) ($cur['ram_gb'] ?? 0) > 0 ? 1 : 0)
                + (((string) ($cur['disk'] ?? '—')) !== '—' ? 1 : 0);
            $newScore = ((int) ($r['vcpu'] ?? 0) > 0 ? 1 : 0)
                + ((float) ($r['ram_gb'] ?? 0) > 0 ? 1 : 0)
                + (((string) ($r['disk'] ?? '—')) !== '—' ? 1 : 0);

            if ($newScore > $curScore) {
                $unique[$key] = $r;
            }
        }

        $out = array_values($unique);
        usort($out, function (array $a, array $b): int {
            $pa = (float) preg_replace('/[^\d.]/', '', (string) ($a['price'] ?? '0'));
            $pb = (float) preg_replace('/[^\d.]/', '', (string) ($b['price'] ?? '0'));
            return $pa <=> $pb;
        });

        return array_slice($out, 0, 18);
    }

    /**
     * @return array<string, mixed>
     */
    private function hetznerSection(): array
    {
        $cfg   = config('vps_catalog.hetzner');
        $token = $cfg['token'] ?? null;
        $base  = [
            'id'           => 'hetzner',
            'name'         => 'Hetzner Cloud',
            'signup_url'   => $cfg['signup_url'],
            'api_docs_url' => $cfg['api_docs_url'],
            'extra_url'    => null,
        ];

        if (is_string($token) && $token !== '') {
            try {
                $res = Http::timeout(20)
                    ->withToken($token)
                    ->acceptJson()
                    ->get('https://api.hetzner.cloud/v1/server_types');

                if ($res->successful()) {
                    $plans = $this->parseHetznerServerTypes($res->json() ?? []);

                    return $base + [
                        'pricing_note' => 'Monthly price is the lowest gross (incl. VAT) we list per plan across regions — confirm at checkout.',
                        'plans'        => $plans,
                    ];
                }
            } catch (\Throwable) {
                // fall through to static
            }
        }

        return $base + [
            'pricing_note' => $cfg['fallback_note'],
            'plans'        => $cfg['fallback_plans'],
        ];
    }

    /**
     * @param  array<string, mixed>  $json
     * @return list<array<string, mixed>>
     */
    private function parseHetznerServerTypes(array $json): array
    {
        $types = $json['server_types'] ?? [];
        if (! is_array($types)) {
            return [];
        }

        $rows = [];
        foreach ($types as $t) {
            if (! is_array($t)) {
                continue;
            }
            if (! empty($t['deprecated'])) {
                continue;
            }

            $prices = $t['prices'] ?? [];
            $minGross = null;
            if (is_array($prices)) {
                foreach ($prices as $p) {
                    if (! is_array($p)) {
                        continue;
                    }
                    // List items: { location, price_monthly: { gross, net } } — or map values keyed by location (same shape).
                    $pm = $p['price_monthly'] ?? null;
                    if (! is_array($pm)) {
                        continue;
                    }
                    $g = $pm['gross'] ?? $pm['net'] ?? null;
                    if ($g === null || $g === '') {
                        continue;
                    }
                    $val = (float) $g;
                    if ($minGross === null || $val < $minGross) {
                        $minGross = $val;
                    }
                }
            }

            if ($minGross === null) {
                continue;
            }

            $mem = (int) ($t['memory'] ?? 0);
            $disk = (int) ($t['disk'] ?? 0);

            $rows[] = [
                'name'        => (string) ($t['name'] ?? 'unknown'),
                'vcpu'        => (int) ($t['cores'] ?? 0),
                'ram_gb'      => $mem > 0 ? round($mem / 1024, $mem % 1024 === 0 ? 0 : 1) : 0,
                'disk'        => $disk > 0 ? $disk.' GB' : '—',
                'price'       => '€'.number_format($minGross, 2, '.', ''),
                'price_note'  => '/mo (incl. VAT, lowest listed region)',
            ];
        }

        usort($rows, function (array $a, array $b): int {
            $pa = (float) preg_replace('/[^\d.]/', '', (string) ($a['price'] ?? '0'));
            $pb = (float) preg_replace('/[^\d.]/', '', (string) ($b['price'] ?? '0'));

            return $pa <=> $pb;
        });

        return array_slice($rows, 0, 18);
    }

    /**
     * @return array<string, mixed>
     */
    private function digitalOceanSection(): array
    {
        $cfg = config('vps_catalog.digitalocean');

        return [
            'id'           => 'digitalocean',
            'name'         => 'DigitalOcean',
            'signup_url'   => $cfg['signup_url'],
            'api_docs_url' => $cfg['api_docs_url'],
            'extra_url'    => null,
            'pricing_note' => $cfg['pricing_note'],
            'plans'        => $cfg['plans'],
        ];
    }
}
