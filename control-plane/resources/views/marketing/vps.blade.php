@extends('layouts.marketing')

@section('title', 'Get a VPS for sshship')
@section('description', 'Compare VPS plans and pricing from Contabo, Hetzner Cloud, and more. sshship works with any Linux server you SSH into.')

@section('content')

<section class="relative border-b border-slate-800 overflow-hidden" data-motion-hero>
    @include('partials.marketing-hero-backdrop', ['heroIntensity' => 'soft'])
    <div class="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-16 lg:py-20">
        <p class="text-xs font-semibold text-sky-400 uppercase tracking-widest mb-3" data-motion-item>Bring your own server</p>
        <h1 class="font-display text-3xl sm:text-4xl font-bold text-slate-50 tracking-tight max-w-3xl" data-motion-item>
            Where to buy a VPS
        </h1>
        <p class="mt-4 text-lg text-slate-400 max-w-2xl leading-relaxed" data-motion-item>
            sshship does not sell infrastructure. You rent a Linux VPS, add our SSH key, and deploy.
            Below are <strong class="text-slate-300">example plans and prices</strong> grouped by provider so you can compare RAM, vCPU, and monthly cost.
        </p>
        <p class="mt-4 text-sm text-slate-500 max-w-2xl" data-motion-item>
            Figures here are for comparison only. We are not affiliated with these providers unless stated elsewhere; pricing and specs change. Always confirm on the provider’s site before you order.
        </p>

        @if(\App\Support\VpsReseller::enabled())
            <div class="mt-8 flex flex-wrap items-center gap-3">
                @auth
                    <a href="{{ route('vps-orders.create') }}"
                       class="inline-flex items-center rounded-xl bg-emerald-500 px-5 py-3 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                        Buy a Contabo VPS via sshship →
                    </a>
                    <a href="{{ route('vps-orders.index') }}"
                       class="inline-flex items-center rounded-xl border border-slate-700 px-5 py-3 text-sm font-semibold text-slate-200 hover:bg-slate-800 transition-colors">
                        View VPS orders →
                    </a>
                @else
                    <a href="{{ route('login') }}"
                       class="inline-flex items-center rounded-xl bg-emerald-500 px-5 py-3 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                        Sign in to buy a VPS →
                    </a>
                @endauth
            </div>
        @endif
    </div>
</section>

<section class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-16 space-y-16">
    @foreach ($catalog['providers'] ?? [] as $p)
        <div class="rounded-xl border border-slate-800 bg-slate-950/40 overflow-hidden">
            <div class="border-b border-slate-800 bg-slate-900/80 px-4 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-lg font-semibold text-slate-100">{{ $p['name'] }}</h2>
                    @if (!empty($p['pricing_note']))
                        <p class="text-xs text-slate-500 mt-1">{{ $p['pricing_note'] }}</p>
                    @endif
                </div>
                <div class="flex flex-wrap gap-3 text-xs">
                    @php
                        $isContabo = isset($p['name']) && is_string($p['name']) && str_contains(strtolower($p['name']), 'contabo');
                        $reseller = \App\Support\VpsReseller::enabled();
                    @endphp

                    @if($reseller && $isContabo)
                        @auth
                            <a href="{{ route('vps-orders.create') }}"
                               class="inline-flex items-center rounded-lg bg-emerald-500 px-3 py-2 font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                                Buy via sshship →
                            </a>
                        @else
                            <a href="{{ route('login') }}"
                               class="inline-flex items-center rounded-lg bg-emerald-500 px-3 py-2 font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                                Sign in to buy →
                            </a>
                        @endauth
                        <a href="{{ $p['signup_url'] }}" target="_blank" rel="noopener noreferrer"
                           class="inline-flex items-center rounded-lg border border-slate-700 px-3 py-2 font-medium text-slate-300 hover:bg-slate-800 transition-colors">
                            Contabo site →
                        </a>
                    @else
                        <a href="{{ $p['signup_url'] }}" target="_blank" rel="noopener noreferrer"
                           class="inline-flex items-center rounded-lg bg-emerald-500 px-3 py-2 font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                            Order / pricing →
                        </a>
                    @endif
                    <a href="{{ $p['api_docs_url'] }}" target="_blank" rel="noopener noreferrer"
                       class="inline-flex items-center rounded-lg border border-slate-600 px-3 py-2 font-medium text-slate-300 hover:bg-slate-800 transition-colors">
                        API docs →
                    </a>
                    @if (!empty($p['extra_url']))
                        <a href="{{ $p['extra_url'] }}" target="_blank" rel="noopener noreferrer"
                           class="inline-flex items-center rounded-lg border border-slate-700 px-3 py-2 font-medium text-slate-400 hover:text-slate-200 transition-colors">
                            Product list →
                        </a>
                    @endif
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-800 text-left text-slate-400">
                            <th class="px-4 py-3 font-medium">Plan / type</th>
                            <th class="px-4 py-3 font-medium">vCPU</th>
                            <th class="px-4 py-3 font-medium">RAM</th>
                            <th class="px-4 py-3 font-medium">Disk</th>
                            <th class="px-4 py-3 font-medium w-40">Price</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80">
                        @foreach ($p['plans'] ?? [] as $row)
                            <tr class="hover:bg-slate-900/40">
                                <td class="px-4 py-3 font-medium text-slate-200">{{ $row['name'] }}</td>
                                <td class="px-4 py-3 text-slate-400">{{ $row['vcpu'] }}</td>
                                <td class="px-4 py-3 text-slate-400">
                                    @php $g = $row['ram_gb'] ?? 0; @endphp
                                    @if (is_numeric($g) && fmod((float) $g, 1.0) === 0.0)
                                        {{ (int) $g }} GB
                                    @else
                                        {{ $g }} GB
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-slate-400">{{ $row['disk'] }}</td>
                                <td class="px-4 py-3 text-slate-200">
                                    <span class="font-semibold text-emerald-400/90">{{ $row['price'] }}</span>
                                    <span class="text-slate-500">{{ $row['price_note'] ?? '' }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach

    <div class="rounded-xl border border-slate-800 overflow-hidden">
        <table class="min-w-full text-sm">
            <thead>
                <tr class="border-b border-slate-800 bg-slate-900/80 text-left">
                    <th class="px-4 py-3 font-semibold text-slate-300">Other providers (API)</th>
                    <th class="px-4 py-3 font-semibold text-slate-300">Links</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-800/80 bg-slate-950/40">
                @foreach ([
                    ['Vultr', 'https://www.vultr.com/', 'https://www.vultr.com/api/'],
                    ['Linode (Akamai)', 'https://www.linode.com/', 'https://www.linode.com/api/v4/'],
                    ['OVHcloud', 'https://www.ovhcloud.com/', 'https://api.ovh.com/'],
                    ['Scaleway', 'https://www.scaleway.com/', 'https://www.scaleway.com/en/developers/api/'],
                    ['AWS Lightsail', 'https://aws.amazon.com/lightsail/', 'https://docs.aws.amazon.com/lightsail/'],
                ] as $r)
                    <tr class="hover:bg-slate-900/50">
                        <td class="px-4 py-3 font-medium text-slate-200">{{ $r[0] }}</td>
                        <td class="px-4 py-3 text-xs space-x-3">
                            <a href="{{ $r[1] }}" target="_blank" rel="noopener noreferrer" class="text-emerald-400 hover:text-emerald-300">Website →</a>
                            <a href="{{ $r[2] }}" target="_blank" rel="noopener noreferrer" class="text-sky-400 hover:text-sky-300">API →</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="max-w-3xl space-y-4 text-sm text-slate-400">
        <h2 class="text-base font-semibold text-slate-200">What you need for sshship</h2>
        <ul class="list-disc list-inside space-y-2">
            <li>A <strong class="text-slate-300">64-bit Linux</strong> server (Ubuntu and Debian are common).</li>
            <li><strong class="text-slate-300">SSH key</strong> access, we do not support password-only login.</li>
            <li>Outbound internet from the VPS for Git, package managers, and (for upload deploys) reaching sshship signed URLs.</li>
        </ul>
        <p>
            After you have an IP and user, add the server in sshship and paste your private key.
            See the <a href="{{ route('docs') }}#ssh-key" class="text-emerald-400 hover:text-emerald-300">docs → SSH key setup</a>.
        </p>
    </div>

    <div class="text-center">
        <a href="{{ route('register') }}"
           class="inline-flex items-center gap-2 rounded-xl bg-emerald-500 px-6 py-3 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
            Create free account
        </a>
        @auth
            <a href="{{ route('servers.index') }}"
               class="ml-3 inline-flex items-center gap-2 rounded-xl border border-slate-700 px-6 py-3 text-sm font-semibold text-slate-200 hover:bg-slate-800 transition-colors">
                Add server in dashboard
            </a>
        @else
            <a href="{{ route('login') }}"
               class="ml-3 inline-flex items-center gap-2 rounded-xl border border-slate-700 px-6 py-3 text-sm font-semibold text-slate-200 hover:bg-slate-800 transition-colors">
                Sign in to add a server
            </a>
        @endauth
    </div>
</section>

@endsection
