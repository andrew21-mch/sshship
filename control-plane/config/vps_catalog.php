<?php

return [

    'cache_ttl_seconds' => (int) env('VPS_CATALOG_CACHE_TTL', 3600),

    'hetzner' => [
        'token' => env('HETZNER_CLOUD_TOKEN'),
        'signup_url' => env('VPS_HETZNER_SIGNUP_URL', 'https://www.hetzner.com/cloud'),
        'api_docs_url' => 'https://docs.hetzner.cloud/',
        'fallback_note' => 'Indicative monthly prices — open Hetzner’s console for current plans and regions.',
        'fallback_plans' => [
            ['name' => 'cx22', 'vcpu' => 2, 'ram_gb' => 4, 'disk' => '40 GB', 'price' => '~€4.51', 'price_note' => '/mo (check console)'],
            ['name' => 'cx32', 'vcpu' => 4, 'ram_gb' => 8, 'disk' => '80 GB', 'price' => '~€7.59', 'price_note' => '/mo'],
            ['name' => 'cx42', 'vcpu' => 8, 'ram_gb' => 16, 'disk' => '160 GB', 'price' => '~€14.39', 'price_note' => '/mo'],
            ['name' => 'cx52', 'vcpu' => 16, 'ram_gb' => 32, 'disk' => '320 GB', 'price' => '~€27.99', 'price_note' => '/mo'],
            ['name' => 'cpx11', 'vcpu' => 2, 'ram_gb' => 2, 'disk' => '40 GB', 'price' => '~€3.79', 'price_note' => '/mo (shared)'],
            ['name' => 'cpx21', 'vcpu' => 3, 'ram_gb' => 4, 'disk' => '80 GB', 'price' => '~€6.59', 'price_note' => '/mo (shared)'],
        ],
    ],

    'contabo' => [
        'signup_url' => env('VPS_CONTABO_SIGNUP_URL', 'https://contabo.com/en/order/vserver-cloud-vps/'),
        'api_docs_url' => 'https://api.contabo.com/',
        'product_page' => 'https://contabo.com/en/product-list/',
        'scrape_enabled' => filter_var(env('VPS_CONTABO_SCRAPE_ENABLED', true), FILTER_VALIDATE_BOOL),
        'scrape_url' => env('VPS_CONTABO_SCRAPE_URL', 'https://contabo.com/en/product-list/'),
        'pricing_note' => 'Cloud VPS list prices (EU region, monthly) — confirm on Contabo before you buy.',
        'fallback_plans' => [
            ['name' => 'Cloud VPS 10', 'vcpu' => 4, 'ram_gb' => 8, 'disk' => '75 GB NVMe', 'price' => '€3.60', 'price_note' => '/mo'],
            ['name' => 'Cloud VPS 20', 'vcpu' => 6, 'ram_gb' => 12, 'disk' => '100 GB NVMe', 'price' => '€5.60', 'price_note' => '/mo'],
            ['name' => 'Cloud VPS 30', 'vcpu' => 8, 'ram_gb' => 24, 'disk' => '200 GB NVMe', 'price' => '€11.20', 'price_note' => '/mo'],
            ['name' => 'Cloud VPS 40', 'vcpu' => 12, 'ram_gb' => 48, 'disk' => '250 GB NVMe', 'price' => '€20.00', 'price_note' => '/mo'],
            ['name' => 'Cloud VPS 50', 'vcpu' => 16, 'ram_gb' => 64, 'disk' => '300 GB NVMe', 'price' => '€29.60', 'price_note' => '/mo'],
            ['name' => 'Cloud VPS 60', 'vcpu' => 18, 'ram_gb' => 96, 'disk' => '350 GB NVMe', 'price' => '€39.20', 'price_note' => '/mo'],
        ],
    ],

    'digitalocean' => [
        'enabled' => filter_var(env('VPS_DIGITALOCEAN_SECTION_ENABLED', true), FILTER_VALIDATE_BOOL),
        'signup_url' => env('VPS_DIGITALOCEAN_SIGNUP_URL', 'https://www.digitalocean.com/pricing/droplets'),
        'api_docs_url' => 'https://docs.digitalocean.com/reference/api/',
        'pricing_note' => 'Typical Droplet tiers (USD, monthly) — verify in DigitalOcean’s pricing before you order.',
        'plans' => [
            ['name' => 'Basic — 512 MiB / 1 vCPU', 'vcpu' => 1, 'ram_gb' => 0.5, 'disk' => '10 GB SSD', 'price' => '$4', 'price_note' => '/mo'],
            ['name' => 'Basic — 1 GiB / 1 vCPU', 'vcpu' => 1, 'ram_gb' => 1, 'disk' => '25 GB SSD', 'price' => '$6', 'price_note' => '/mo'],
            ['name' => 'Basic — 2 GiB / 1 vCPU', 'vcpu' => 1, 'ram_gb' => 2, 'disk' => '50 GB SSD', 'price' => '$12', 'price_note' => '/mo'],
            ['name' => 'Basic — 2 vCPU / 4 GiB', 'vcpu' => 2, 'ram_gb' => 4, 'disk' => '80 GB SSD', 'price' => '$24', 'price_note' => '/mo'],
            ['name' => 'Basic — 4 vCPU / 8 GiB', 'vcpu' => 4, 'ram_gb' => 8, 'disk' => '160 GB SSD', 'price' => '$48', 'price_note' => '/mo'],
        ],
    ],

];
