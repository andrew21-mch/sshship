<?php

return [
    'enabled' => (bool) env('VPS_RESELLER_ENABLED', false),

    'stripe' => [
        // Stripe Price ID for the Contabo VPS subscription.
        'price_id' => (string) env('VPS_RESELLER_STRIPE_PRICE_ID', ''),
    ],

    'contabo' => [
        'api_base' => (string) env('CONTABO_API_BASE', 'https://api.contabo.com'),
        'token_url' => (string) env('CONTABO_TOKEN_URL', 'https://auth.contabo.com/auth/realms/contabo/protocol/openid-connect/token'),
        'client_id' => (string) env('CONTABO_CLIENT_ID', ''),
        'client_secret' => (string) env('CONTABO_CLIENT_SECRET', ''),
        'api_user' => (string) env('CONTABO_API_USER', ''),
        'api_password' => (string) env('CONTABO_API_PASSWORD', ''),

        // Conservative defaults; can be overridden per-order.
        'default_image_id' => (string) env('CONTABO_DEFAULT_IMAGE_ID', ''),
        'default_user' => (string) env('CONTABO_DEFAULT_USER', 'root'),
    ],

    // Server-side allowlists (v1: keep small & explicit).
    'allowed_regions' => array_values(array_filter(explode(',', (string) env('VPS_RESELLER_ALLOWED_REGIONS', 'EU')))),
    'allowed_plan_codes' => array_values(array_filter(explode(',', (string) env('VPS_RESELLER_ALLOWED_PLAN_CODES', 'V92')))),
];

