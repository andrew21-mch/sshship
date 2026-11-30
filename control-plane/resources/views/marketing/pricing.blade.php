@extends('layouts.marketing')

@section('title', 'Pricing – sshship')
@section('description', 'Start free with monitoring and deploys. Upgrade when you need more. Prices adjust to your currency at checkout.')

@section('content')

<section class="px-5 py-16 sm:px-8 sm:py-24"
         data-pricing-page
         data-billing-scope
         data-billing-default-mode="monthly"
         data-billing-plan-codes="starter,pro,business"
         data-motion-hero>

    <div class="mx-auto max-w-7xl">

        {{-- Header --}}
        <div class="mb-14 sm:mb-20">
            <h1 class="max-w-3xl font-display text-4xl font-medium tracking-tight text-slate-50 sm:text-6xl" data-motion-item>
                {{ __('Start free.') }}
            </h1>
            <p class="mt-6 max-w-xl text-base leading-relaxed text-slate-400 sm:text-lg" data-motion-item>
                {{ __('Deploy to your own VPS on every plan. Metrics and alerts start on Starter. You pay for your servers, not ours.') }}
                <span id="currency-badge" class="text-slate-500">{{ __('Prices in USD') }}</span>
            </p>

            <div class="mt-8 flex items-center gap-6 text-sm">
                <button type="button" data-billing-mode="monthly"
                        class="font-medium text-slate-50 transition-colors">
                    {{ __('Monthly') }}
                </button>
                <button type="button" data-billing-mode="yearly"
                        class="font-medium text-slate-500 transition-colors hover:text-slate-200">
                    {{ __('Yearly · 20% off') }}
                </button>
            </div>
        </div>

        {{-- Plans --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 max-w-6xl mx-auto">

            {{-- Free --}}
            <div class="flex flex-col border border-slate-800 p-6">
                <div>
                    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">{{ __('Free') }}</p>
                    <div class="mt-3 flex items-baseline gap-1">
                        <span class="text-4xl font-bold text-slate-50">$0</span>
                        <span class="text-slate-400 text-sm">/mo</span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500 h-4">{{ __('Forever free') }}</p>
                    <p class="mt-4 text-sm text-slate-400">{{ __('Deploy your first project. No card needed.') }}</p>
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
                        {{ __($f) }}
                    </li>
                    @endforeach
                </ul>

                <p class="mt-4 text-xs text-slate-500">
                    {{ __('Metrics & threshold alerts on Starter+. Docker/systemd & log-pattern alerts on Pro+.') }}
                </p>

                <a href="{{ route('register') }}"
                   class="mt-7 block w-full rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-center text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                    {{ __('Get started free') }}
                </a>
            </div>

            {{-- Starter --}}
            <div class="flex flex-col border border-slate-800 p-6">
                <div>
                    <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">{{ __('Starter') }}</p>
                    <div class="mt-3 flex items-baseline gap-1">
                        <span class="monthly-price text-4xl font-bold text-slate-50">$5</span>
                        <span class="yearly-price hidden text-4xl font-bold text-slate-50">$4</span>
                        <span class="text-slate-400 text-sm">/mo</span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500 h-4 yearly-note hidden">Billed $48/yr · Save $12</p>
                    <p class="mt-4 text-sm text-slate-400">{{ __('For solo devs running real projects.') }}</p>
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
                        'Pull request previews (1 at a time)',
                        'Slack / Discord alerts',
                    ] as $f)
                    <li class="flex items-center gap-2">
                        <svg class="h-3.5 w-3.5 text-emerald-400 shrink-0" viewBox="0 0 16 16" fill="currentColor"><path d="M12.207 4.793a1 1 0 0 1 0 1.414l-5 5a1 1 0 0 1-1.414 0l-2-2a1 1 0 0 1 1.414-1.414L6.5 9.086l4.293-4.293a1 1 0 0 1 1.414 0z"/></svg>
                        {{ __($f) }}
                    </li>
                    @endforeach
                </ul>

                <a href="{{ auth()->check() ? route('billing.quick', ['starter', 'monthly']) : route('register') }}"
                   class="starter-monthly-btn mt-7 block w-full rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-center text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                    {{ __('Subscribe') }}
                </a>
                <a href="{{ auth()->check() ? route('billing.quick', ['starter', 'yearly']) : route('register') }}"
                   class="starter-yearly-btn hidden mt-7 block w-full rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-center text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                    {{ __('Subscribe') }}
                </a>
            </div>

            {{-- Pro (highlighted) --}}
            <div class="relative flex flex-col border border-slate-500 p-6">
                <div>
                    <p class="text-xs font-medium text-slate-400">{{ __('Most popular') }}</p>
                    <p class="mt-2 text-xs font-semibold uppercase tracking-wider text-slate-300">{{ __('Pro') }}</p>
                    <div class="mt-3 flex items-baseline gap-1">
                        <span class="monthly-price text-4xl font-bold text-slate-50">$12</span>
                        <span class="yearly-price hidden text-4xl font-bold text-slate-50">$9</span>
                        <span class="text-slate-400 text-sm">/mo</span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500 h-4 yearly-note hidden">Billed $108/yr · Save $36</p>
                    <p class="mt-4 text-sm text-slate-400">{{ __('Teams shipping to production daily.') }}</p>
                </div>

                <ul class="mt-6 space-y-2 text-sm text-slate-300 flex-1">
                    @foreach([
                        'Up to 5 users',
                        'Unlimited servers',
                        'Unlimited projects',
                        'Everything in Starter',
                        'Pull request previews (5 at a time)',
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
                        {{ __($f) }}
                    </li>
                    @endforeach
                </ul>

                <a href="{{ auth()->check() ? route('billing.quick', ['pro', 'monthly']) : route('register') }}"
                   class="pro-monthly-btn mt-7 block w-full bg-slate-50 px-4 py-2.5 text-center text-sm font-medium text-slate-950 transition-colors hover:bg-slate-200">
                    {{ __('Subscribe') }}
                </a>
                <a href="{{ auth()->check() ? route('billing.quick', ['pro', 'yearly']) : route('register') }}"
                   class="pro-yearly-btn mt-7 hidden block w-full bg-slate-50 px-4 py-2.5 text-center text-sm font-medium text-slate-950 transition-colors hover:bg-slate-200">
                    {{ __('Subscribe') }}
                </a>
            </div>

            {{-- Business --}}
            <div class="flex flex-col border border-slate-800 p-6">
                <div>
                    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">{{ __('Business') }}</p>
                    <div class="mt-3 flex items-baseline gap-1">
                        <span class="monthly-price text-4xl font-bold text-slate-50">$24</span>
                        <span class="yearly-price hidden text-4xl font-bold text-slate-50">$19</span>
                        <span class="text-slate-400 text-sm">/mo</span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500 h-4 yearly-note hidden">Billed $228/yr · Save $60</p>
                    <p class="mt-4 text-sm text-slate-400">{{ __('Growing companies with large teams.') }}</p>
                </div>

                <ul class="mt-6 space-y-2 text-sm text-slate-300 flex-1">
                    @foreach([
                        'Unlimited users',
                        'Unlimited servers',
                        'Everything in Pro',
                        'Pull request previews (20 at a time)',
                        'Audit log export',
                        'Custom retention policies',
                        'SLA uptime guarantee',
                        'SSO (OIDC / Okta / Entra)',
                        'Dedicated support',
                    ] as $f)
                    <li class="flex items-center gap-2">
                        <svg class="h-3.5 w-3.5 text-emerald-400 shrink-0" viewBox="0 0 16 16" fill="currentColor"><path d="M12.207 4.793a1 1 0 0 1 0 1.414l-5 5a1 1 0 0 1-1.414 0l-2-2a1 1 0 0 1 1.414-1.414L6.5 9.086l4.293-4.293a1 1 0 0 1 1.414 0z"/></svg>
                        {{ __($f) }}
                    </li>
                    @endforeach
                </ul>

                <a href="{{ auth()->check() ? route('billing.quick', ['business', 'monthly']) : route('register') }}"
                   class="business-monthly-btn mt-7 block w-full rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-center text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                    {{ __('Subscribe') }}
                </a>
                <a href="{{ auth()->check() ? route('billing.quick', ['business', 'yearly']) : route('register') }}"
                   class="business-yearly-btn hidden mt-7 block w-full rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-center text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                    {{ __('Subscribe') }}
                </a>
            </div>
        </div>

        {{-- Trial note --}}
        <p class="mt-8 text-center text-sm text-slate-500">
            {{ __('The Free plan needs no card. Paid plans are prepaid monthly or yearly with Mobile Money, local cards or an international card.') }}
        </p>

        {{-- Location-based pricing notice (auto-detected, no callout for any specific region) --}}
        <div id="local-pricing-bar"
             class="mt-8 max-w-3xl mx-auto hidden rounded-xl border border-slate-700 bg-slate-900/80 px-5 py-3.5 flex items-center justify-between gap-4 text-sm">
            <div class="flex items-center gap-2.5 text-slate-300 min-w-0">
                <span id="local-flag" class="text-lg shrink-0"></span>
                <span id="local-msg" class="truncate"></span>
            </div>
            <button type="button" data-dismiss-local-pricing
                    class="shrink-0 text-slate-500 hover:text-slate-300 transition-colors text-xs">
                {{ __('Dismiss') }}
            </button>
        </div>

        {{-- Comparison table --}}
        <div class="mt-20 max-w-4xl mx-auto overflow-x-auto">
            <h2 class="text-2xl font-bold text-slate-50 text-center mb-8">{{ __('Compare plans') }}</h2>
            <table class="w-full text-sm border-collapse">
                <thead>
                    <tr class="border-b border-slate-800">
                        <th class="text-left py-3 pr-6 text-slate-400 font-medium w-1/3">{{ __('Feature') }}</th>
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
                        ['Pull request previews',  false,    '1',       '5',    '20'],
                        ['Teams & roles',          false,    false,     true,   true],
                        ['Multi-server deploy',    false,    false,     true,   true],
                        ['NGINX load balancing',   false,    false,     true,   true],
                        ['DB backup scheduling',   false,    false,     true,   true],
                        ['Server-to-server migration', false, false,    true,   true],
                        ['Audit log',              false,    false,     true,   true],
                        ['Audit log export',       false,    false,     false,  true],
                        ['SSO',                    false,    false,     false,  true],
                        ['Support',                'Community', 'Email', 'Priority', 'Dedicated'],
                    ];
                    @endphp
                    @foreach ($rows as [$label, $free, $starter, $pro, $biz])
                    <tr class="hover:bg-slate-800/20 transition-colors">
                        <td class="py-3 pr-6 text-slate-400">{{ __($label) }}</td>
                        @foreach([$free, $starter, $pro, $biz] as $val)
                        <td class="py-3 px-3 text-center">
                            @if ($val === true)
                                <svg class="h-4 w-4 text-emerald-400 mx-auto" viewBox="0 0 16 16" fill="currentColor"><path d="M12.207 4.793a1 1 0 0 1 0 1.414l-5 5a1 1 0 0 1-1.414 0l-2-2a1 1 0 0 1 1.414-1.414L6.5 9.086l4.293-4.293a1 1 0 0 1 1.414 0z"/></svg>
                            @elseif ($val === false)
                                <svg class="h-4 w-4 text-slate-700 mx-auto" viewBox="0 0 16 16" fill="currentColor"><path d="M3.72 3.72a.75.75 0 011.06 0L8 6.94l3.22-3.22a.75.75 0 111.06 1.06L9.06 8l3.22 3.22a.75.75 0 11-1.06 1.06L8 9.06l-3.22 3.22a.75.75 0 01-1.06-1.06L6.94 8 3.72 4.78a.75.75 0 010-1.06z"/></svg>
                            @else
                                <span class="text-slate-300 text-xs font-medium">{{ __($val) }}</span>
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
            <h2 class="text-2xl font-bold text-slate-50 text-center mb-8">{{ __('Common questions') }}</h2>
            <div class="space-y-3">
                @foreach([
                    ['Do I need to provide my own servers?',
                     'Yes. sshship connects to VPS servers you already own or rent (Hetzner €3/mo, DigitalOcean, Vultr, Contabo, etc.) via SSH. We are the deployment tool, not the hosting provider.'],
                    ['What is the Free plan actually limited to?',
                     '1 server, 3 projects, 50 deployments per month. Enough to deploy a personal project or run a demo. Core features like Git deploys, SSL, and NGINX are fully included.'],
                    ['Can I pay in my local currency?',
                     'Yes, in most African markets. At checkout you choose the country you are paying from and see a fixed price in your currency (for example 3,000 FCFA a month for Starter in Cameroon and francophone West Africa). Depending on your country you can pay with Mobile Money (MTN, Orange, Airtel, M-Pesa, Wave and others), local cards or bank, or an international card. No international card is required where Mobile Money is available.'],
                    ['Why does this page show USD?',
                     'USD is the reference price. Your exact local price and the payment methods available to you are shown at checkout once you pick your country.'],
                    ['Is sshship hosted?',
                     'Yes. We run the app and execution layer. You add your own VPS over SSH. We never replace your hosting provider.'],
                    ['What happens when I exceed the Free plan limits?',
                     'You will be notified and given the option to upgrade. We do not delete your data or cut off in-progress deployments.'],
                    ['Is it a subscription? What if I stop paying?',
                     'Plans are prepaid for a month or a year, so there is nothing to cancel and no surprise charges. When your paid period ends, your workspace moves to Free plan limits. Nothing is deleted, and you can renew any time to unlock everything again.'],
                ] as [$q, $a])
                <details class="group cursor-pointer border-b border-slate-800 py-4">
                    <summary class="flex items-center justify-between text-sm font-medium text-slate-200 list-none select-none">
                        {{ __($q) }}
                        <svg class="h-4 w-4 text-slate-500 shrink-0 ml-4 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/></svg>
                    </summary>
                    <p class="mt-3 text-sm text-slate-400">{{ __($a) }}</p>
                </details>
                @endforeach
            </div>
        </div>

        {{-- Bottom CTA --}}
        <div class="mt-20 text-center">
            <h2 class="text-2xl font-bold text-slate-50">{{ __('Ready to deploy?') }}</h2>
            <p class="mt-3 text-slate-400">{{ __('Start on the free plan. No card. No commitment.') }}</p>
            <a href="{{ route('register') }}"
               class="mt-6 inline-flex items-center bg-slate-50 px-6 py-3 text-sm font-medium text-slate-950 transition-colors hover:bg-slate-200">
                {{ __('Create free account') }}
            </a>
        </div>

    </div>
</section>

@endsection
