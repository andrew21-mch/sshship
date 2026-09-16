@extends('layouts.marketing')

@section('title', 'Deploy to your VPS without DevOps drama')
@section('description', 'Connect your VPS over SSH and deploy apps in minutes. Run commands, manage servers, and optionally monitor and view logs, without complex DevOps tools.')

@section('content')

{{-- Hero --}}
<section class="relative isolate overflow-hidden w-full flex items-start pt-10 pb-10 sm:pt-14 sm:pb-14 lg:pt-16 lg:pb-16"
         data-motion-hero>
    @include('partials.marketing-hero-backdrop')

    <div class="relative mx-auto max-w-7xl px-5 sm:px-6 lg:px-8 w-full">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-8 xl:gap-10 lg:items-stretch">
            <div class="lg:col-span-7 text-center lg:text-left min-w-0">
                <div class="mb-4 sm:mb-5 inline-flex items-center rounded-full border border-sky-500/25 bg-sky-500/10 px-4 py-1.5 text-[11px] sm:text-xs text-sky-200 gap-2"
                     data-motion-item>
                    <span class="h-1.5 w-1.5 rounded-full bg-sky-400 animate-pulse"></span>
                    Deploy and monitor over SSH
                </div>

                <h1 class="mx-auto lg:mx-0 max-w-[22rem] sm:max-w-4xl lg:max-w-none font-display text-[2.05rem] leading-[1.12] sm:text-5xl sm:leading-[1.08] xl:text-6xl xl:leading-[1.06] font-bold tracking-tight text-slate-50"
                    data-motion-item>
                    Deploy to your VPS in minutes
                    <span class="block sm:inline text-sky-300"> without DevOps drama</span>
                </h1>

                <p class="mx-auto lg:mx-0 mt-5 sm:mt-7 max-w-[26rem] sm:max-w-2xl text-base sm:text-lg text-slate-400 leading-relaxed"
                   data-motion-item>
                    sshship.cloud connects to your servers over SSH so you can deploy, run commands, and keep an eye on health from one place.
                    <span class="text-slate-300">Your apps stay on your VPS</span>, not locked into someone else's cluster.
                </p>

                <div class="mt-8 sm:mt-10 flex flex-col sm:flex-row items-stretch sm:items-center justify-center lg:justify-start gap-3 sm:gap-4"
                     data-motion-item>
                    @auth
                        <a href="{{ route('dashboard') }}"
                           class="btn-primary w-full sm:w-auto">
                            Go to dashboard
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                            </svg>
                        </a>
                    @else
                        <a href="{{ route('register') }}"
                           class="btn-primary w-full sm:w-auto">
                            Get started free
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                            </svg>
                        </a>
                        <a href="{{ route('docs') }}"
                           class="inline-flex w-full sm:w-auto justify-center items-center gap-2 rounded-xl border border-slate-700 bg-slate-900/60 px-6 py-3 text-sm font-semibold text-slate-200 hover:bg-slate-800 hover:border-slate-600 transition-colors">
                            Read the docs
                        </a>
                    @endauth
                </div>
            </div>

            <div class="lg:col-span-5 w-full max-w-lg mx-auto lg:max-w-none min-w-0 lg:flex lg:flex-col" data-motion-item>
                <div class="rounded-2xl border border-slate-700/60 bg-slate-900/90 shadow-xl shadow-black/40 ring-1 ring-slate-700/40 overflow-hidden backdrop-blur-sm lg:flex-1 lg:flex lg:flex-col lg:min-h-0"
                     data-home-hero-terminal
                     aria-hidden="true">
                    <div class="flex items-center gap-2 border-b border-slate-800 px-3 py-2.5">
                        <span class="h-2.5 w-2.5 rounded-full bg-red-500/80"></span>
                        <span class="h-2.5 w-2.5 rounded-full bg-yellow-500/80"></span>
                        <span class="h-2.5 w-2.5 rounded-full bg-emerald-500/80"></span>
                        <span class="ml-2 text-[10px] text-slate-500 font-mono truncate">bash · monitoring &amp; ops</span>
                    </div>
                    <div class="p-3 sm:p-4 flex flex-col flex-1 min-h-[320px] sm:min-h-[440px] lg:min-h-[520px]">
                        <div data-terminal-scroll
                             class="flex-1 min-h-[200px] sm:min-h-[280px] max-h-[240px] sm:max-h-[360px] lg:max-h-[400px] lg:min-h-[240px] overflow-y-auto overflow-x-hidden overscroll-contain rounded-lg border border-slate-800/70 bg-slate-950/75 p-2.5 sm:p-3 shadow-inner shadow-black/20 [scrollbar-width:thin] [scrollbar-color:rgba(71,85,105,0.6)_transparent]">
                            <div data-terminal-history class="font-mono text-[10px] sm:text-xs leading-relaxed"></div>
                        </div>
                        <div class="shrink-0 mt-3 pt-3 border-t border-slate-800/80">
                            <div class="flex flex-wrap items-baseline gap-x-0.5 gap-y-0.5 font-mono text-[10px] sm:text-xs">
                                <span class="text-slate-400/90 shrink-0 select-none">user@prod</span><span class="text-slate-600 select-none">:</span><span class="text-sky-400/80 select-none">~</span><span class="text-slate-500 select-none">$ </span>
                                <span data-terminal-cmd class="text-slate-200 break-all min-h-[1.15em]"></span><span data-terminal-cursor class="inline-block w-1.5 h-3.5 sm:h-4 bg-sky-400/90 ml-0.5 rounded-sm animate-pulse shrink-0 align-middle" aria-hidden="true"></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- Feature grid --}}
<section class="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 pt-4 pb-16 sm:pt-6 sm:pb-20 lg:pt-8 lg:pb-24"
         id="features"
         data-motion-section>
    <div class="text-center mb-12 sm:mb-14" data-motion-reveal>
        <h2 class="font-display text-3xl sm:text-4xl font-bold text-slate-50 tracking-tight">
            Deploys and server health in one place
        </h2>
        <p class="mt-4 text-slate-400 max-w-xl mx-auto">
            Ship from Git or a zip, watch CPU and disk, and inspect every run from the same dashboard.
        </p>
    </div>

    <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
        @php
            $features = [
                [
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />',
                    'title' => 'Metrics & alerts',
                    'desc'  => 'On Starter+: watch CPU, RAM, and disk, plus optional log watches. Get notified by email, Slack, or Discord before things break.',
                    'color' => 'sky',
                ],
                [
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z" />',
                    'title' => 'Secure SSH access',
                    'desc'  => 'Connect with SSH keys only — no passwords stored. Keys stay private to your account and are used only to reach your servers.',
                    'color' => 'emerald',
                ],
                [
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9.776c.112-.017.227-.026.344-.026h15.812c.117 0 .232.009.344.026m-16.5 0a2.25 2.25 0 00-1.883 2.542l.857 6a2.25 2.25 0 002.227 1.932H19.05a2.25 2.25 0 002.227-1.932l.857-6a2.25 2.25 0 00-1.883-2.542m-16.5 0V6A2.25 2.25 0 016 3.75h3.879a1.5 1.5 0 011.06.44l2.122 2.12a1.5 1.5 0 001.06.44H18A2.25 2.25 0 0120.25 9v.776" />',
                    'title' => 'Git + .zip deployments',
                    'desc'  => 'Ship from GitHub or GitLab, or upload a .zip. Your app is prepared and released on the VPS you already run.',
                    'color' => 'blue',
                ],
                [
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 010 1.972l-11.54 6.347a1.125 1.125 0 01-1.667-.986V5.653z" />',
                    'title' => 'Build command pipeline',
                    'desc'  => 'List the commands your app needs. They run in order on your server; a failure stops the deploy and shows up clearly in the logs.',
                    'color' => 'violet',
                ],
                [
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />',
                    'title' => 'Webhook triggers',
                    'desc'  => 'Push to your branch and sshship can start a deploy automatically — with a verified GitHub webhook you control.',
                    'color' => 'amber',
                ],
                [
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M6.75 7.5l3 2.25-3 2.25m4.5 0h3m-9 8.25h13.5A2.25 2.25 0 0021 18V6a2.25 2.25 0 00-2.25-2.25H5.25A2.25 2.25 0 003 6v12a2.25 2.25 0 002.25 2.25z" />',
                    'title' => 'Live deploy runs',
                    'desc'  => 'Watch deploys as they run on your VPS, with live output and history in the dashboard. Your runtime stays on your machine.',
                    'color' => 'cyan',
                ],
                [
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z" />',
                    'title' => 'Deployment history & logs',
                    'desc'  => 'Every deploy keeps status, timing, and full logs so you can revisit what shipped and when.',
                    'color' => 'rose',
                ],
            ];
        @endphp

        @foreach ($features as $feature)
        <article class="group relative rounded-xl border border-slate-800 bg-slate-900/60 p-6 card-hover" data-motion-reveal>
            <div class="mb-4 inline-flex h-10 w-10 items-center justify-center rounded-lg
                @if($feature['color'] === 'emerald') bg-emerald-500/15 text-emerald-400
                @elseif($feature['color'] === 'indigo') bg-indigo-500/15 text-indigo-400
                @elseif($feature['color'] === 'sky')  bg-sky-500/15 text-sky-400
                @elseif($feature['color'] === 'blue') bg-blue-500/15 text-blue-400
                @elseif($feature['color'] === 'violet') bg-violet-500/15 text-violet-400
                @elseif($feature['color'] === 'amber') bg-amber-500/15 text-amber-400
                @elseif($feature['color'] === 'cyan') bg-cyan-500/15 text-cyan-400
                @else bg-rose-500/15 text-rose-400 @endif">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                    {!! $feature['icon'] !!}
                </svg>
            </div>
            <h3 class="text-sm font-semibold text-slate-100 mb-2">{{ $feature['title'] }}</h3>
            <p class="text-sm text-slate-400 leading-relaxed">{!! $feature['desc'] !!}</p>
        </article>
        @endforeach
    </div>
</section>

{{-- CTA --}}
<section class="relative border-t border-slate-800" data-motion-section>
    <div class="pointer-events-none absolute inset-0 grid-bg opacity-60"></div>
    <div class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-emerald-500/30 to-transparent"></div>
    <div class="relative mx-auto max-w-3xl px-4 sm:px-6 lg:px-8 py-24 text-center" data-motion-reveal>
        <h2 class="font-display text-3xl sm:text-4xl font-bold text-slate-50 tracking-tight">
            Ready to ship with confidence?
        </h2>
        <p class="mt-4 text-slate-400">
            Connect a VPS in minutes. No cloud vendor lock-in: your servers, your data.
        </p>
        <div class="mt-8 flex flex-col sm:flex-row items-center justify-center gap-4">
            @auth
                <a href="{{ route('dashboard') }}"
                   class="btn-primary">
                    Open dashboard
                </a>
            @else
                <a href="{{ route('register') }}"
                   class="btn-primary">
                    Create your account
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                    </svg>
                </a>
                <a href="{{ route('docs') }}"
                   class="inline-flex items-center gap-2 rounded-xl border border-slate-700 px-8 py-3.5 text-sm font-semibold text-slate-200 hover:bg-slate-800 transition-colors">
                    View the docs
                </a>
            @endauth
        </div>
    </div>
</section>

@endsection
