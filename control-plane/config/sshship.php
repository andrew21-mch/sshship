<?php

// Read SSHSHIP_<NAME>, falling back to the legacy STACKPILOT_<NAME> so existing
// installs keep working without editing .env.
$env = static fn (string $name, mixed $default = null): mixed => env('SSHSHIP_'.$name) ?? env('STACKPILOT_'.$name) ?? $default;

// Public host of this install (e.g. sshship.cloud), used for brand labels and
// default contact addresses so self-hosted installs never show the hosted
// product's domain. Override with SSHSHIP_BRAND_HOST.
$brandHost = (static function () use ($env): string {
    $host = trim((string) $env('BRAND_HOST', ''));
    if ($host === '') {
        $host = (string) (parse_url((string) env('APP_URL', ''), PHP_URL_HOST) ?: '');
    }
    $host = preg_replace('/^www\./i', '', $host) ?: $host;

    return $host !== '' ? strtolower($host) : 'localhost';
})();

return [

    /*
    | Brand host: shown in email/receipt headers and used for default contact
    | addresses (hello@<brand_host>).
    */
    'brand_host' => $brandHost,

    /*
    |--------------------------------------------------------------------------
    | Dedicated secrets encryption key (production strongly recommended)
    |--------------------------------------------------------------------------
    |
    | Base64-encoded 32-byte key for libsodium secretbox on SSH keys, deploy keys,
    | webhook secrets, env var values, and backup credentials. Stored separately
    | from APP_KEY (e.g. only in your secret manager / env on app workers).
    |
    | Generate: php artisan sshship:generate-secrets-key
    | After setting: php artisan sshship:reencrypt-secrets
    |
    */
    'secrets' => [
        'key' => $env('SECRETS_KEY'),
        /*
        | AWS KMS CMK id or ARN for envelope encryption (recommended in production).
        | When set, new secret writes use KMS-wrapped data keys (sp3:). IAM must allow
        | kms:GenerateDataKey, kms:Decrypt, kms:DescribeKey on this key.
        | Uses default AWS credential chain (env, instance role, etc.).
        */
        'kms_key_id' => $env('SECRETS_KMS_KEY_ID'),
        'kms_region' => $env('SECRETS_KMS_REGION', env('AWS_DEFAULT_REGION', 'us-east-1')),
        'kms_grant_tokens' => $env('SECRETS_KMS_GRANT_TOKENS'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Suspicious request shield (IP temporary ban)
    |--------------------------------------------------------------------------
    |
    | After repeated 401/403/429 or a burst of 404s, the IP is blocked for a cooldown.
    | Uses the default cache store (Redis recommended in production).
    |
    */
    'security' => [
        'ip_shield_enabled' => filter_var($env('IP_SHIELD', true), FILTER_VALIDATE_BOOL),
        /** Strikes within strike_window_seconds before a ban */
        'strike_max' => (int) $env('IP_STRIKE_MAX', 25),
        'strike_window_seconds' => (int) $env('IP_STRIKE_WINDOW', 300),
        'ban_minutes' => (int) $env('IP_BAN_MINUTES', 30),
        /** Many 404s in one minute ⇒ longer ban (path scanning) */
        'not_found_per_minute_max' => (int) $env('IP_404_PER_MINUTE', 80),
        'not_found_ban_minutes' => (int) $env('IP_404_BAN_MINUTES', 60),
        /** Skip recording strikes (health, webhooks, executor → control-plane internal API) */
        'excluded_patterns' => [
            'up',
            'login',
            'register',
            'password/*',
            'two-factor/*',
            'stripe/*',
            'webhooks/*',
            'api/v1/webhooks/*',
            'api/v1/heartbeat/*',
            'api/v1/login',
            'api/v1/login/*',
            'api/v1/auth/*',
            'api/internal/*',
            'status/*',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Load balancer (NGINX on entry VPS)
    |--------------------------------------------------------------------------
    |
    | acme_webroot is only for Let's Encrypt HTTP-01 files on the balancer.
    | It is not your application deploy path — backends still serve from deploy_path.
    |
    */
    'load_balancer' => [
        'acme_webroot' => $env('LB_ACME_WEBROOT', '/var/www/stackpilot-acme'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Support (tickets + contact page)
    |--------------------------------------------------------------------------
    |
    | notify_email: receives an email when a user opens a new ticket (optional).
    | public_email: shown on the Contact, Privacy and Terms pages (defaults to hello@<brand_host>).
    | Self-hosters: set SSHSHIP_SUPPORT_PUBLIC_EMAIL / SSHSHIP_SUPPORT_NOTIFY_EMAIL in .env.
    |
    */
    'support' => [
        'public_email' => $env('SUPPORT_PUBLIC_EMAIL') ?: 'hello@'.$brandHost,
        'notify_email' => $env('SUPPORT_NOTIFY_EMAIL')
            ?: ($env('SUPPORT_PUBLIC_EMAIL') ?: 'hello@'.$brandHost),
    ],

    /*
    |--------------------------------------------------------------------------
    | Server metrics (raw samples + retention)
    |--------------------------------------------------------------------------
    |
    | Raw 1-minute samples in server_metrics are pruned after raw_retention_hours.
    | Hourly/daily rollups (servers:metrics-rollup) keep longer history for charts/exports.
    | Pruning runs after each collect and hourly via servers:prune-metrics — existing rows
    | beyond the window are removed gradually in batches, not in one destructive pass.
    |
    */
    'metrics' => [
        'raw_retention_hours' => (int) $env('METRICS_RAW_RETENTION_HOURS', 24),
        'prune_batch_size' => (int) $env('METRICS_PRUNE_BATCH_SIZE', 5000),
        /*
        | Daily per-mount snapshots (survives raw metric prune) for growth forecasts.
        | Alert when a mount is projected to fill within alert_eta_days at the fitted rate.
        */
        'disk_growth' => [
            'lookback_days' => (int) $env('DISK_GROWTH_LOOKBACK_DAYS', 14),
            'min_samples' => (int) $env('DISK_GROWTH_MIN_SAMPLES', 3),
            'min_span_days' => (int) $env('DISK_GROWTH_MIN_SPAN_DAYS', 2),
            'alert_eta_days' => (int) $env('DISK_GROWTH_ALERT_ETA_DAYS', 14),
            'alert_min_rate_gb_per_day' => (float) $env('DISK_GROWTH_ALERT_MIN_RATE', 0.1),
            'alert_cooldown_hours' => (int) $env('DISK_GROWTH_ALERT_COOLDOWN_HOURS', 24),
            'snapshot_retention_days' => (int) $env('DISK_GROWTH_RETENTION_DAYS', 400),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Hidden features
    |--------------------------------------------------------------------------
    |
    | Side features kept in the codebase but out of the product: no menu entry, no links,
    | and their pages return 404. Existing data is untouched. Comma-separated; set to "none"
    | to show everything. Known keys: object_storage, github_runners, db_migrations.
    |
    */
    'hidden_features' => (static function (): array {
        $raw = strtolower(trim((string) env('SSHSHIP_HIDDEN_FEATURES', 'object_storage,github_runners,db_migrations')));
        if ($raw === '' || $raw === 'none') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    })(),

    /*
    |--------------------------------------------------------------------------
    | Observatory (standalone React metrics UI)
    |--------------------------------------------------------------------------
    |
    | Public Observatory origin for SSO handoff (“Open Observatory”) and UI links.
    | When OBSERVATORY_URL is unset/empty:
    |   - local → http://localhost:5173
    |   - otherwise → https://observatory.<APP_URL host> (www. stripped)
    |
    */
    'observatory_url' => (static function (): string {
        $explicit = trim((string) env('OBSERVATORY_URL', ''));
        if ($explicit !== '') {
            return rtrim($explicit, '/');
        }

        if (env('APP_ENV', 'production') === 'local') {
            return 'http://localhost:5173';
        }

        $appUrl = trim((string) env('APP_URL', ''));
        if ($appUrl === '') {
            return '';
        }

        $host = parse_url($appUrl, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return '';
        }

        $host = preg_replace('/^www\./i', '', $host) ?: $host;

        // Hosted product default
        if ($host === 'sshship.cloud' || str_ends_with($host, '.sshship.cloud')) {
            return 'https://observatory.sshship.cloud';
        }

        return 'https://observatory.'.$host;
    })(),

    // UI languages. English strings are the translation keys; French lives in lang/fr.json.
    'locales' => ['en', 'fr'],

    'billing' => [
        /*
        | Optional paid-plan trial in days (Stripe subscription trial).
        | Default 0 — the product already has a free tier for trying the app.
        | Set STRIPE_SUBSCRIPTION_TRIAL_DAYS=14 in .env if you want card-up-front trials.
        */
        'trial_days' => (int) env('STRIPE_SUBSCRIPTION_TRIAL_DAYS', 0),

        'stripe_price_starter_monthly'  => env('STRIPE_PRICE_STARTER_MONTHLY', ''),
        'stripe_price_starter_yearly'   => env('STRIPE_PRICE_STARTER_YEARLY', ''),
        'stripe_price_pro_monthly'       => env('STRIPE_PRICE_PRO_MONTHLY', ''),
        'stripe_price_pro_yearly'        => env('STRIPE_PRICE_PRO_YEARLY', ''),
        'stripe_price_business_monthly'  => env('STRIPE_PRICE_BUSINESS_MONTHLY', ''),
        'stripe_price_business_yearly'   => env('STRIPE_PRICE_BUSINESS_YEARLY', ''),

        /*
        | Tranzak (Cameroon MTN/Orange Mobile Money)
        | Base plan pricing is stored in USD in the database; Tranzak collections are typically in XAF.
        */
        'tranzak_base_url' => env('TRANZAK_BASE_URL', 'https://dsapi.tranzak.me'),
        'tranzak_app_id'   => env('TRANZAK_APP_ID', ''),
        'tranzak_api_key'  => env('TRANZAK_API_KEY', ''),
        // Required: webhooks are rejected when this is empty.
        'tranzak_webhook_auth_key' => env('TRANZAK_WEBHOOK_AUTH_KEY', ''),

        /*
        | pawaPay — Mobile Money across ~20 African countries (MTN, Orange, Airtel, M-Pesa, Wave…).
        | Hidden at checkout until PAWAPAY_API_TOKEN is set.
        | Dashboard → callback URL for deposits: https://<your-domain>/webhooks/pawapay
        */
        'pawapay_base_url'  => env('PAWAPAY_BASE_URL', 'https://api.sandbox.pawapay.io'), // live: https://api.pawapay.io
        'pawapay_api_token' => env('PAWAPAY_API_TOKEN', ''),
        // Comma list; empty = every country in pawapay_default_countries.
        'pawapay_countries' => array_values(array_filter(array_map('trim', explode(',', (string) env('PAWAPAY_COUNTRIES', ''))))),
        'pawapay_default_countries' => ['CM', 'CI', 'SN', 'BJ', 'BF', 'GA', 'CG', 'CD', 'GH', 'NG', 'SL', 'KE', 'UG', 'TZ', 'RW', 'ZM', 'MW', 'MZ', 'ET'],

        /*
        | dLocal — local cards, bank transfer and wallets via hosted redirect checkout.
        | Hidden at checkout until DLOCAL_LOGIN, DLOCAL_TRANS_KEY and DLOCAL_SECRET_KEY are set.
        */
        'dlocal_base_url'   => env('DLOCAL_BASE_URL', 'https://sandbox.dlocal.com'), // live: https://api.dlocal.com
        'dlocal_login'      => env('DLOCAL_LOGIN', ''),
        'dlocal_trans_key'  => env('DLOCAL_TRANS_KEY', ''),
        'dlocal_secret_key' => env('DLOCAL_SECRET_KEY', ''),
        'dlocal_countries'  => array_values(array_filter(array_map('trim', explode(',', (string) env('DLOCAL_COUNTRIES', ''))))),
        'dlocal_default_countries' => ['NG', 'KE', 'GH', 'ZA', 'EG', 'MA', 'CM', 'CI', 'SN', 'UG', 'TZ', 'RW', 'ZM', 'TN', 'BJ', 'BF'],

        // FX provider (USD base). open.er-api.com returns every currency we need, unauthenticated.
        'fx_usd_url' => env('FX_USD_URL', 'https://open.er-api.com/v6/latest/USD'),
        // Local charges are refused when the stored rate is older than this (fixed prices still work).
        'fx_max_age_hours' => (int) env('FX_MAX_AGE_HOURS', 72),

        /*
        | Fixed local prices (major units). These win over FX so customers see a stable number.
        | Anything not listed falls back to USD × FX, rounded to a clean step.
        | Defaults ≈ USD price list ($5/$12/$24, yearly $48/$108/$228) at ~565 XAF per USD.
        */
        'local_prices' => [
            'XAF' => [
                'starter'  => ['monthly' => 3000,  'yearly' => 27000],
                'pro'      => ['monthly' => 7000,  'yearly' => 60000],
                'business' => ['monthly' => 14000, 'yearly' => 130000],
            ],
            'XOF' => [
                'starter'  => ['monthly' => 3000,  'yearly' => 27000],
                'pro'      => ['monthly' => 7000,  'yearly' => 60000],
                'business' => ['monthly' => 14000, 'yearly' => 130000],
            ],
        ],
    ],

];
