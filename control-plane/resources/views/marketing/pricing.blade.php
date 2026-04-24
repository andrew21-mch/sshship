@extends('layouts.marketing')

@section('title', 'Pricing – sshship')
@section('description', 'Start free with monitoring and deploys. Upgrade when you need more. Prices adjust to your currency at checkout.')

@section('content')

<section class="relative py-16 sm:py-24 px-4 sm:px-6 lg:px-8 overflow-x-hidden">
    <div class="absolute inset-0 grid-bg opacity-40"></div>
    <div class="pointer-events-none absolute inset-x-0 top-0 h-72 bg-gradient-to-b from-emerald-500/5 to-transparent"></div>

    <div class="relative mx-auto max-w-7xl">

        {{-- Header --}}
        <div class="text-center mb-12 sm:mb-16">
            <div class="mb-5 inline-flex flex-wrap items-center justify-center gap-2 rounded-full border border-slate-700 bg-slate-800/60 px-4 py-1.5 text-xs text-slate-300">
                <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                Free forever tier · No credit card required
                <span class="text-slate-600">·</span>
                <span id="currency-badge" class="text-slate-400">Prices in USD</span>
            </div>
            <h1 class="text-4xl sm:text-5xl font-bold text-slate-50 tracking-tight">
                Start free.<br class="hidden sm:block">
                <span class="text-emerald-400">Grow when you're ready.</span>
            </h1>
            <p class="mt-5 text-lg text-slate-400 max-w-2xl mx-auto">
                Deploy to your own VPS on every plan; <strong class="text-slate-300 font-medium">metrics and alerts from Starter up</strong>.
                You only pay for your servers — not ours.
            </p>

            {{-- Billing toggle --}}
            <div class="mt-8 inline-flex items-center gap-1 rounded-full border border-slate-700 bg-slate-900 p-1 text-sm max-w-full overflow-x-auto">
                <button id="btn-monthly" onclick="setBilling('monthly')"
                        class="rounded-full px-5 py-1.5 font-medium transition-colors bg-slate-700 text-slate-50">
                    Monthly
                </button>
                <button id="btn-yearly" onclick="setBilling('yearly')"
                        class="rounded-full px-5 py-1.5 font-medium transition-colors text-slate-400 hover:text-slate-200">
                    Yearly
                    <span class="ml-1.5 rounded-full bg-emerald-500/20 px-2 py-0.5 text-[11px] text-emerald-400 font-semibold">–20%</span>
                </button>
            </div>
        </div>

        {{-- Plans --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 max-w-6xl mx-auto">

            {{-- Free --}}
            <div class="rounded-2xl border border-slate-800 bg-slate-900/60 p-6 flex flex-col">
                <div>
                    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Free</p>
                    <div class="mt-3 flex items-baseline gap-1">
                        <span class="text-4xl font-bold text-slate-50">$0</span>
                        <span class="text-slate-400 text-sm">/mo</span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500 h-4">Forever free</p>
                    <p class="mt-4 text-sm text-slate-400">Deploy your first project. No card needed.</p>
                </div>

                <ul class="mt-6 space-y-2 text-sm text-slate-300 flex-1">
                    @foreach([
                        '1 user',
                        '1 server',
                        '3 projects',
                        '50 deployments / month',
                        'Git & .zip deployments',
                        'SSL & NGINX',
                        'Community support',
                    ] as $f)
                    <li class="flex items-center gap-2">
                        <svg class="h-3.5 w-3.5 text-emerald-400 shrink-0" viewBox="0 0 16 16" fill="currentColor"><path d="M12.207 4.793a1 1 0 0 1 0 1.414l-5 5a1 1 0 0 1-1.414 0l-2-2a1 1 0 0 1 1.414-1.414L6.5 9.086l4.293-4.293a1 1 0 0 1 1.414 0z"/></svg>
                        {{ $f }}
                    </li>
                    @endforeach
                </ul>

                <p class="mt-4 text-xs text-slate-500">
                    Metrics &amp; threshold alerts on Starter+. Docker/systemd &amp; log-pattern alerts on Pro+.
                </p>

                <a href="{{ route('register') }}"
                   class="mt-7 block w-full rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-center text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                    Get started free
                </a>
            </div>

            {{-- Starter --}}
            <div class="rounded-2xl border border-slate-700 bg-slate-900/60 p-6 flex flex-col">
                <div>
                    <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Starter</p>
                    <div class="mt-3 flex items-baseline gap-1">
                        <span class="monthly-price text-4xl font-bold text-slate-50">$5</span>
                        <span class="yearly-price hidden text-4xl font-bold text-slate-50">$4</span>
                        <span class="text-slate-400 text-sm">/mo</span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500 h-4 yearly-note hidden">Billed $48/yr · Save $12</p>
                    <p class="mt-4 text-sm text-slate-400">For solo devs running real projects.</p>
                </div>

                <ul class="mt-6 space-y-2 text-sm text-slate-300 flex-1">
                    @foreach([
                        '1 user',
                        'Up to 5 servers',
                        'Unlimited projects',
                        'Unlimited deployments',
                        'Everything in Free',
                        'Docker Compose',
                        'Server metrics & alerts',
                        'Web SSH terminal',
                        'Deployment rollback',
                        'Slack / Discord alerts',
                    ] as $f)
                    <li class="flex items-center gap-2">
                        <svg class="h-3.5 w-3.5 text-emerald-400 shrink-0" viewBox="0 0 16 16" fill="currentColor"><path d="M12.207 4.793a1 1 0 0 1 0 1.414l-5 5a1 1 0 0 1-1.414 0l-2-2a1 1 0 0 1 1.414-1.414L6.5 9.086l4.293-4.293a1 1 0 0 1 1.414 0z"/></svg>
                        {{ $f }}
                    </li>
                    @endforeach
                </ul>

                <a href="{{ auth()->check() ? route('billing.quick', ['starter', 'monthly']) : route('register') }}"
                   class="starter-monthly-btn mt-7 block w-full rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-center text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                    Subscribe
                </a>
                <a href="{{ auth()->check() ? route('billing.quick', ['starter', 'yearly']) : route('register') }}"
                   class="starter-yearly-btn hidden mt-7 block w-full rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-center text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                    Subscribe
                </a>
            </div>

            {{-- Pro (highlighted) --}}
            <div class="rounded-2xl border border-emerald-500/50 bg-slate-900 p-6 flex flex-col relative shadow-[0_0_50px_-6px_rgba(52,211,153,0.18)]">
                <div class="absolute -top-3.5 left-1/2 -translate-x-1/2 rounded-full bg-emerald-500 px-4 py-1 text-[11px] font-bold text-slate-950 uppercase tracking-wider whitespace-nowrap">
                    Most popular
                </div>
                <div>
                    <p class="text-xs font-semibold text-emerald-400 uppercase tracking-wider">Pro</p>
                    <div class="mt-3 flex items-baseline gap-1">
                        <span class="monthly-price text-4xl font-bold text-slate-50">$12</span>
                        <span class="yearly-price hidden text-4xl font-bold text-slate-50">$9</span>
                        <span class="text-slate-400 text-sm">/mo</span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500 h-4 yearly-note hidden">Billed $108/yr · Save $36</p>
                    <p class="mt-4 text-sm text-slate-400">Teams shipping to production daily.</p>
                </div>

                <ul class="mt-6 space-y-2 text-sm text-slate-300 flex-1">
                    @foreach([
                        'Up to 5 users',
                        'Unlimited servers',
                        'Unlimited projects',
                        'Everything in Starter',
                        'Docker & systemd monitoring (UI, streams, log alerts)',
                        'Status pages',
                        'Remote file browser',
                        'Teams & roles',
                        'Multi-server deployments',
                        'NGINX load balancing (multi-VPS)',
                        'Deployment environments',
                        'Zero-downtime deploys',
                        'Database backup scheduling',
                        'API tokens (scoped)',
                        'Audit log',
                        'Priority support',
                    ] as $f)
                    <li class="flex items-center gap-2">
                        <svg class="h-3.5 w-3.5 text-emerald-400 shrink-0" viewBox="0 0 16 16" fill="currentColor"><path d="M12.207 4.793a1 1 0 0 1 0 1.414l-5 5a1 1 0 0 1-1.414 0l-2-2a1 1 0 0 1 1.414-1.414L6.5 9.086l4.293-4.293a1 1 0 0 1 1.414 0z"/></svg>
                        {{ $f }}
                    </li>
                    @endforeach
                </ul>

                <a href="{{ auth()->check() ? route('billing.quick', ['pro', 'monthly']) : route('register') }}"
                   class="pro-monthly-btn mt-7 block w-full rounded-lg bg-emerald-500 px-4 py-2.5 text-center text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                    Subscribe
                </a>
                <a href="{{ auth()->check() ? route('billing.quick', ['pro', 'yearly']) : route('register') }}"
                   class="pro-yearly-btn hidden mt-7 block w-full rounded-lg bg-emerald-500 px-4 py-2.5 text-center text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                    Subscribe
                </a>
            </div>

            {{-- Business --}}
            <div class="rounded-2xl border border-slate-800 bg-slate-900/60 p-6 flex flex-col">
                <div>
                    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Business</p>
                    <div class="mt-3 flex items-baseline gap-1">
                        <span class="monthly-price text-4xl font-bold text-slate-50">$24</span>
                        <span class="yearly-price hidden text-4xl font-bold text-slate-50">$19</span>
                        <span class="text-slate-400 text-sm">/mo</span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500 h-4 yearly-note hidden">Billed $228/yr · Save $60</p>
                    <p class="mt-4 text-sm text-slate-400">Growing companies with large teams.</p>
                </div>

                <ul class="mt-6 space-y-2 text-sm text-slate-300 flex-1">
                    @foreach([
                        'Unlimited users',
                        'Unlimited servers',
                        'Everything in Pro',
                        'Audit log export',
                        'Custom retention policies',
                        'SLA uptime guarantee',
                        'SSO (coming soon)',
                        'Dedicated support',
                    ] as $f)
                    <li class="flex items-center gap-2">
                        <svg class="h-3.5 w-3.5 text-emerald-400 shrink-0" viewBox="0 0 16 16" fill="currentColor"><path d="M12.207 4.793a1 1 0 0 1 0 1.414l-5 5a1 1 0 0 1-1.414 0l-2-2a1 1 0 0 1 1.414-1.414L6.5 9.086l4.293-4.293a1 1 0 0 1 1.414 0z"/></svg>
                        {{ $f }}
                    </li>
                    @endforeach
                </ul>

                <a href="{{ auth()->check() ? route('billing.quick', ['business', 'monthly']) : route('register') }}"
                   class="business-monthly-btn mt-7 block w-full rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-center text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                    Subscribe
                </a>
                <a href="{{ auth()->check() ? route('billing.quick', ['business', 'yearly']) : route('register') }}"
                   class="business-yearly-btn hidden mt-7 block w-full rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-center text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                    Subscribe
                </a>
            </div>
        </div>

        {{-- Trial note --}}
        <p class="mt-8 text-center text-sm text-slate-500">
            The <span class="text-slate-300">Free</span> tier needs no card. Paid plans use Stripe Checkout. If this sshship instance offers a subscription trial, you’ll see it at checkout.
        </p>

        {{-- Location-based pricing notice (auto-detected, no callout for any specific region) --}}
        <div id="local-pricing-bar"
             class="mt-8 max-w-3xl mx-auto hidden rounded-xl border border-slate-700 bg-slate-900/80 px-5 py-3.5 flex items-center justify-between gap-4 text-sm">
            <div class="flex items-center gap-2.5 text-slate-300 min-w-0">
                <span id="local-flag" class="text-lg shrink-0"></span>
                <span id="local-msg" class="truncate"></span>
            </div>
            <button onclick="document.getElementById('local-pricing-bar').classList.add('hidden')"
                    class="shrink-0 text-slate-500 hover:text-slate-300 transition-colors text-xs">
                Dismiss
            </button>
        </div>

        {{-- Comparison table --}}
        <div class="mt-20 max-w-4xl mx-auto overflow-x-auto">
            <h2 class="text-2xl font-bold text-slate-50 text-center mb-8">Compare plans</h2>
            <table class="w-full text-sm border-collapse">
                <thead>
                    <tr class="border-b border-slate-800">
                        <th class="text-left py-3 pr-6 text-slate-400 font-medium w-1/3">Feature</th>
                        @foreach(['Free', 'Starter', 'Pro', 'Business'] as $plan)
                            <th class="text-center py-3 px-3 text-slate-300 font-semibold {{ $plan === 'Pro' ? 'text-emerald-400' : '' }}">{{ $plan }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                    @php
                    $rows = [
                        ['Users',                  '1',      '1',       '5',    'Unlimited'],
                        ['Servers',                '1',      '5',       '∞',    '∞'],
                        ['Projects',               '3',      '∞',       '∞',    '∞'],
                        ['Deployments / month',    '50',     '∞',       '∞',    '∞'],
                        ['Git deployments',        true,     true,      true,   true],
                        ['Docker Compose',         false,    true,      true,   true],
                        ['SSL & NGINX',            true,     true,      true,   true],
                        ['Web SSH terminal',       false,    true,      true,   true],
                        ['Remote file browser',    false,    false,     true,   true],
                        ['Server metrics',         false,    true,      true,   true],
                        ['Monitoring alerts',      false,    true,      true,   true],
                        ['Docker & systemd monitoring', false, false, true,   true],
                        ['Status pages',           false,    false,     true,   true],
                        ['Deployment rollback',    false,    true,      true,   true],
                        ['Teams & roles',          false,    false,     true,   true],
                        ['Multi-server deploy',    false,    false,     true,   true],
                        ['NGINX load balancing',   false,    false,     true,   true],
                        ['DB backup scheduling',   false,    false,     true,   true],
                        ['Server-to-server migration', false, false,    true,   true],
                        ['Audit log',              false,    false,     true,   true],
                        ['Audit log export',       false,    false,     false,  true],
                        ['SSO',                    false,    false,     false,  'Soon'],
                        ['Support',                'Community', 'Email', 'Priority', 'Dedicated'],
                    ];
                    @endphp
                    @foreach ($rows as [$label, $free, $starter, $pro, $biz])
                    <tr class="hover:bg-slate-800/20 transition-colors">
                        <td class="py-3 pr-6 text-slate-400">{{ $label }}</td>
                        @foreach([$free, $starter, $pro, $biz] as $val)
                        <td class="py-3 px-3 text-center">
                            @if ($val === true)
                                <svg class="h-4 w-4 text-emerald-400 mx-auto" viewBox="0 0 16 16" fill="currentColor"><path d="M12.207 4.793a1 1 0 0 1 0 1.414l-5 5a1 1 0 0 1-1.414 0l-2-2a1 1 0 0 1 1.414-1.414L6.5 9.086l4.293-4.293a1 1 0 0 1 1.414 0z"/></svg>
                            @elseif ($val === false)
                                <svg class="h-4 w-4 text-slate-700 mx-auto" viewBox="0 0 16 16" fill="currentColor"><path d="M3.72 3.72a.75.75 0 011.06 0L8 6.94l3.22-3.22a.75.75 0 111.06 1.06L9.06 8l3.22 3.22a.75.75 0 11-1.06 1.06L8 9.06l-3.22 3.22a.75.75 0 01-1.06-1.06L6.94 8 3.72 4.78a.75.75 0 010-1.06z"/></svg>
                            @else
                                <span class="text-slate-300 text-xs font-medium">{{ $val }}</span>
                            @endif
                        </td>
                        @endforeach
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- FAQ --}}
        <div class="mt-20 max-w-3xl mx-auto">
            <h2 class="text-2xl font-bold text-slate-50 text-center mb-8">Common questions</h2>
            <div class="space-y-3">
                @foreach([
                    ['Do I need to provide my own servers?',
                     'Yes. sshship connects to VPS servers you already own or rent (Hetzner €3/mo, DigitalOcean, Vultr, Contabo, etc.) via SSH. We are the deployment tool — not the hosting provider.'],
                    ['What is the Free plan actually limited to?',
                     '1 server, 3 projects, 50 deployments per month. Enough to deploy a personal project or run a demo. Core features like Git deploys, SSL, and NGINX are fully included.'],
                    ['How does local / purchasing-power pricing work?',
                     'At checkout, pricing is automatically adjusted based on your billing address — not your IP address. This means using a VPN has no effect on what you actually pay: the price is always tied to where your payment method is registered. We accept cards, Paystack, Flutterwave, and mobile money, so no international card is required.'],
                    ['I am using a VPN. Will I see the wrong price?',
                     'Possibly — the price preview on this page uses your IP to make an educated guess, but the final price at checkout is always determined by your billing address and payment method. So even if this page shows a USD price, you will see your local price when you actually check out.'],
                    ['Is sshship hosted?',
                     'Yes. We run the app and execution layer. You add your own VPS over SSH — we never replace your hosting provider.'],
                    ['What happens when I exceed the Free plan limits?',
                     'You will be notified and given the option to upgrade. We do not delete your data or cut off in-progress deployments.'],
                    ['What happens if I cancel?',
                     'You drop to the Free plan limits immediately. Your data is kept for 30 days on the paid tier before being reduced to Free plan constraints.'],
                ] as [$q, $a])
                <details class="group rounded-xl border border-slate-800 bg-slate-900/60 px-5 py-4 cursor-pointer">
                    <summary class="flex items-center justify-between text-sm font-medium text-slate-200 list-none select-none">
                        {{ $q }}
                        <svg class="h-4 w-4 text-slate-500 shrink-0 ml-4 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/></svg>
                    </summary>
                    <p class="mt-3 text-sm text-slate-400">{{ $a }}</p>
                </details>
                @endforeach
            </div>
        </div>

        {{-- Bottom CTA --}}
        <div class="mt-20 text-center">
            <h2 class="text-2xl font-bold text-slate-50">Ready to deploy?</h2>
            <p class="mt-3 text-slate-400">Start on the free plan. No card. No commitment.</p>
            <a href="{{ route('register') }}"
               class="mt-6 inline-flex items-center gap-2 rounded-xl bg-emerald-500 px-7 py-3.5 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Create free account
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
            </a>
        </div>

    </div>
</section>

<script>
function setBilling(mode) {
    const yearly = mode === 'yearly';
    document.querySelectorAll('.monthly-price').forEach(el => el.classList.toggle('hidden', yearly));
    document.querySelectorAll('.yearly-price').forEach(el => el.classList.toggle('hidden', !yearly));
    document.querySelectorAll('.yearly-note').forEach(el => el.classList.toggle('hidden', !yearly));
    // Toggle CTA buttons per plan per interval
    ['starter','pro','business'].forEach(p => {
        document.querySelectorAll(`.${p}-monthly-btn`).forEach(el => el.classList.toggle('hidden', yearly));
        document.querySelectorAll(`.${p}-yearly-btn`).forEach(el => el.classList.toggle('hidden', !yearly));
    });
    const mBtn = document.getElementById('btn-monthly');
    const yBtn = document.getElementById('btn-yearly');
    mBtn.classList.toggle('bg-slate-700', !yearly);
    mBtn.classList.toggle('text-slate-50', !yearly);
    mBtn.classList.toggle('text-slate-400', yearly);
    yBtn.classList.toggle('bg-slate-700', yearly);
    yBtn.classList.toggle('text-slate-50', yearly);
    yBtn.classList.toggle('text-slate-400', !yearly);
}

// ── Location-aware pricing (IP hint only — actual price at checkout uses billing address) ──────
(function () {
    // Groups countries by currency / purchasing-power tier.
    // The actual discount is applied at checkout by the payment processor (Paddle / Stripe Tax).
    // This UI only shows a helpful note — no "special regions", everyone sees their own info.
    const regions = {
        // Tier A — USD (no change, just confirm)
        USD: { flag: '🇺🇸', currency: 'USD', symbol: '$', note: 'Prices shown in USD.' },
        // Tier B — Euro zone
        EUR: { flag: '🇪🇺', currency: 'EUR', symbol: '€', note: 'Prices shown in USD · charged in EUR at checkout.' },
        // Tier C — British pound
        GBP: { flag: '🇬🇧', currency: 'GBP', symbol: '£', note: 'Prices shown in USD · charged in GBP at checkout.' },
        // Tier D — Local purchasing-power adjusted (many markets)
        PPP: { flag: '🌍', currency: 'local', symbol: '', note: 'Prices shown in USD · local pricing applied automatically at checkout based on your billing country.' },
    };

    // Map ISO country codes → tier key.
    // This is just for the notice — NOT for enforcement (enforcement is at billing address).
    const countryTier = {
        // Euro zone sample
        DE:'EUR',FR:'EUR',IT:'EUR',ES:'EUR',NL:'EUR',PT:'EUR',BE:'EUR',AT:'EUR',FI:'EUR',
        GR:'EUR',IE:'EUR',SK:'EUR',SI:'EUR',EE:'EUR',LV:'EUR',LT:'EUR',LU:'EUR',MT:'EUR',CY:'EUR',
        // GBP
        GB:'GBP',
        // USD (no note needed)
        US:'USD', CA:'USD', AU:'USD', NZ:'USD', SG:'USD', HK:'USD', JP:'USD', KR:'USD', CH:'USD', SE:'USD', NO:'USD', DK:'USD',
        // PPP-adjusted markets (purchasing power parity)
        NG:'PPP',GH:'PPP',KE:'PPP',TZ:'PPP',UG:'PPP',ET:'PPP',SN:'PPP',CI:'PPP',CM:'PPP',RW:'PPP',ZA:'PPP',
        IN:'PPP',PK:'PPP',BD:'PPP',LK:'PPP',NP:'PPP',PH:'PPP',ID:'PPP',VN:'PPP',TH:'PPP',MY:'PPP',MM:'PPP',
        BR:'PPP',MX:'PPP',AR:'PPP',CO:'PPP',PE:'PPP',EC:'PPP',VE:'PPP',UY:'PPP',PY:'PPP',BO:'PPP',
        EG:'PPP',MA:'PPP',DZ:'PPP',TN:'PPP',LY:'PPP',SD:'PPP',
        UA:'PPP',PL:'PPP',RO:'PPP',HU:'PPP',BG:'PPP',HR:'PPP',RS:'PPP',BA:'PPP',MK:'PPP',MD:'PPP',GE:'PPP',AM:'PPP',
        TR:'PPP',
    };

    async function detect() {
        try {
            // ip-api.com is free for non-commercial, no API key needed
            const r = await fetch('https://ip-api.com/json/?fields=countryCode', { signal: AbortSignal.timeout(3000) });
            if (!r.ok) return;
            const { countryCode } = await r.json();
            if (!countryCode) return;

            const tier = countryTier[countryCode] ?? 'PPP';
            const info = regions[tier];

            // Update currency badge in header
            const badge = document.getElementById('currency-badge');
            if (badge) badge.textContent = `Prices in ${info.currency.toUpperCase()}`;

            // Show notice bar only if not USD (USD users see no bar — they're already home)
            if (tier !== 'USD') {
                const bar = document.getElementById('local-pricing-bar');
                const flag = document.getElementById('local-flag');
                const msg  = document.getElementById('local-msg');
                if (bar && flag && msg) {
                    flag.textContent = info.flag;
                    msg.textContent  = info.note;
                    bar.classList.remove('hidden');
                    bar.classList.add('flex');
                }
            }
        } catch (_) {
            // silently ignore — network blocked, VPN, etc.
        }
    }

    detect();
})();
</script>

@endsection
