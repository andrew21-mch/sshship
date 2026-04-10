@extends('layouts.marketing')

@section('title', 'sshship — deploy to your VPS from one platform')
@section('description', 'sshship runs the dashboard and deploy pipeline. Connect your VPS over SSH, ship from Git or .zip, and keep workloads on the servers you choose.')

@section('content')

{{-- Hero --}}
<section class="relative isolate flex items-center justify-center overflow-hidden py-14 sm:py-0 min-h-[calc(100vh-3.5rem)] w-full">
    {{-- Background effects --}}
    <div class="absolute inset-0 grid-bg opacity-50"></div>
    <div class="pointer-events-none absolute -top-40 left-1/2 -translate-x-1/2 h-[420px] w-[640px] sm:h-[500px] sm:w-[900px] rounded-full bg-emerald-500/8 blur-3xl"></div>
    <div class="pointer-events-none absolute top-1/3 -right-40 h-72 w-72 rounded-full bg-indigo-500/10 blur-3xl hidden sm:block"></div>

    <div class="relative mx-auto max-w-7xl px-5 sm:px-6 lg:px-8 py-10 sm:py-24 text-center">
        {{-- Badge --}}
        <div class="mb-5 inline-flex items-center rounded-full border border-emerald-500/30 bg-emerald-500/10 px-4 py-1.5 text-[11px] sm:text-xs text-emerald-300 gap-2">
            <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
            Your VPS · Your keys · One dashboard
        </div>

        <h1 class="mx-auto max-w-[22rem] sm:max-w-4xl text-[2.05rem] leading-[1.12] sm:text-6xl sm:leading-[1.08] lg:text-7xl font-bold tracking-tight text-slate-50">
            Deploy to your VPS
            <span class="block sm:inline text-emerald-400">without the complexity</span>
        </h1>

        <p class="mx-auto mt-5 sm:mt-7 max-w-[26rem] sm:max-w-2xl text-base sm:text-lg text-slate-400 leading-relaxed">
            Connect any Linux VPS over SSH, push from Git or upload a <code class="text-slate-300 bg-slate-800 px-1.5 py-0.5 rounded text-sm">.zip</code>,
            define your build commands, and sshship handles the rest.
            No Docker fleet to run yourself. Your apps stay on the VPS you choose.
        </p>

        <div class="mt-8 sm:mt-10 flex flex-col sm:flex-row items-stretch sm:items-center justify-center gap-3 sm:gap-4">
            @auth
                <a href="{{ route('dashboard') }}"
                   class="inline-flex w-full sm:w-auto justify-center items-center gap-2 rounded-xl bg-emerald-500 px-6 py-3 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors glow-emerald">
                    Go to dashboard
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                    </svg>
                </a>
            @else
                <a href="{{ route('register') }}"
                   class="inline-flex w-full sm:w-auto justify-center items-center gap-2 rounded-xl bg-emerald-500 px-6 py-3 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors glow-emerald">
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

        {{-- Terminal mockup --}}
        <div class="mx-auto mt-10 sm:mt-16 w-full max-w-3xl rounded-2xl border border-slate-700/60 bg-slate-900/80 shadow-2xl overflow-hidden backdrop-blur-sm">
            <div class="flex items-center gap-2 border-b border-slate-800 px-4 py-3">
                <span class="h-3 w-3 rounded-full bg-red-500/80"></span>
                <span class="h-3 w-3 rounded-full bg-yellow-500/80"></span>
                <span class="h-3 w-3 rounded-full bg-emerald-500/80"></span>
                <span class="ml-4 text-[11px] sm:text-xs text-slate-500 font-mono truncate">deployment #42 · my-api · production</span>
            </div>
            <pre class="p-4 sm:p-5 text-left font-mono text-[11px] sm:text-xs text-slate-300 leading-relaxed overflow-x-auto"><code><span class="text-slate-500">[00:00]</span> <span class="text-emerald-400">✔</span>  Deployment started
<span class="text-slate-500">[00:01]</span> <span class="text-sky-400">→</span>  Cloning git@github.com:you/my-api.git (branch: main)
<span class="text-slate-500">[00:03]</span> <span class="text-sky-400">→</span>  Running build commands...
<span class="text-slate-500">[00:03]</span>     composer install --no-dev --optimize-autoloader
<span class="text-slate-500">[00:07]</span>     php artisan migrate --force
<span class="text-slate-500">[00:07]</span>     php artisan config:cache
<span class="text-slate-500">[00:07]</span>     php artisan route:cache
<span class="text-slate-500">[00:08]</span> <span class="text-sky-400">→</span>  Restarting PHP-FPM...
<span class="text-slate-500">[00:08]</span> <span class="text-emerald-400">✔</span>  <span class="text-emerald-300 font-semibold">Deployment completed successfully in 8s</span></code></pre>
        </div>
    </div>
</section>

{{-- Feature grid --}}
<section class="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-24" id="features">
    <div class="text-center mb-16">
        <h2 class="text-3xl sm:text-4xl font-bold text-slate-50 tracking-tight">
            Everything you need to ship
        </h2>
        <p class="mt-4 text-slate-400 max-w-xl mx-auto">
            Connect the servers you already rent or own, automate deploys, and see every run in one place.
        </p>
    </div>

    <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
        @php
            $features = [
                [
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z" />',
                    'title' => 'SSH key-only auth',
                    'desc'  => 'SSH private keys are encrypted at rest. No passwords stored. Keys are used only to reach your server for deploys and related actions — never logged.',
                    'color' => 'emerald',
                ],
                [
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9.776c.112-.017.227-.026.344-.026h15.812c.117 0 .232.009.344.026m-16.5 0a2.25 2.25 0 00-1.883 2.542l.857 6a2.25 2.25 0 002.227 1.932H19.05a2.25 2.25 0 002.227-1.932l.857-6a2.25 2.25 0 00-1.883-2.542m-16.5 0V6A2.25 2.25 0 016 3.75h3.879a1.5 1.5 0 011.06.44l2.122 2.12a1.5 1.5 0 001.06.44H18A2.25 2.25 0 0120.25 9v.776" />',
                    'title' => 'Git + .zip deployments',
                    'desc'  => 'Clone or pull from GitHub/GitLab using SSH deploy keys per project. Or upload a .zip artifact — it\'s downloaded via signed URL on your VPS and extracted.',
                    'color' => 'sky',
                ],
                [
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 010 1.972l-11.54 6.347a1.125 1.125 0 01-1.667-.986V5.653z" />',
                    'title' => 'Build command pipeline',
                    'desc'  => 'Define an ordered list of shell commands. They run sequentially under <code>set -euo pipefail</code> — any failure stops the deploy and surfaces in the logs.',
                    'color' => 'violet',
                ],
                [
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />',
                    'title' => 'Webhook triggers',
                    'desc'  => 'HMAC-validated GitHub webhooks kick off deploys automatically. The webhook secret is encrypted at rest and shown to you only once.',
                    'color' => 'amber',
                ],
                [
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M6.75 7.5l3 2.25-3 2.25m4.5 0h3m-9 8.25h13.5A2.25 2.25 0 0021 18V6a2.25 2.25 0 00-2.25-2.25H5.25A2.25 2.25 0 003 6v12a2.25 2.25 0 002.25 2.25z" />',
                    'title' => 'Remote deploy runs',
                    'desc'  => 'When you deploy, commands run on your VPS over SSH with live logs, timeouts, and history in the dashboard — your runtime stays where you put it.',
                    'color' => 'cyan',
                ],
                [
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z" />',
                    'title' => 'Deployment history & logs',
                    'desc'  => 'Every deploy is tracked with timestamps, status, and full stdout/stderr logs. Re-inspect any past run directly from the dashboard.',
                    'color' => 'rose',
                ],
            ];
        @endphp

        @foreach ($features as $feature)
        <article class="group relative rounded-xl border border-slate-800 bg-slate-900/60 p-6 card-hover">
            <div class="mb-4 inline-flex h-10 w-10 items-center justify-center rounded-lg
                @if($feature['color'] === 'emerald') bg-emerald-500/15 text-emerald-400
                @elseif($feature['color'] === 'sky')  bg-sky-500/15 text-sky-400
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

{{-- Trust / data boundary (high level — detail lives in docs) --}}
<section class="relative border-t border-slate-800 bg-slate-900/30">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-24">
        <div class="lg:grid lg:grid-cols-2 lg:gap-16 lg:items-center">
            <div>
                <h2 class="text-3xl font-bold text-slate-50 tracking-tight">
                    Your apps stay on your servers
                </h2>
                <p class="mt-4 text-slate-400 leading-relaxed">
                    <strong class="text-slate-200">sshship</strong> hosts the dashboard: sign-in, teams, billing, and the credentials you choose to store with us.
                    Workloads run <strong class="text-slate-200">on the VPS you connect</strong> — we don’t host your application data or runtime on our side.
                </p>

                <dl class="mt-8 space-y-5">
                    @foreach([
                        ['One pipeline for Git and uploads', 'Prepare on your server, then run your build commands in order — same flow whether you use Git or a .zip.'],
                        ['Reliable deploy runs', 'Deploys are tracked end-to-end so a restart doesn’t lose your place; failed steps are visible and you can retry.'],
                        ['Full logs in one place', 'Stdout and stderr from each run are saved so you can audit what shipped and when.'],
                    ] as [$title, $desc])
                    <div class="flex gap-3">
                        <span class="mt-0.5 flex-shrink-0 h-5 w-5 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center text-[10px]">✓</span>
                        <div>
                            <dt class="text-sm font-medium text-slate-200">{{ $title }}</dt>
                            <dd class="mt-0.5 text-sm text-slate-400">{{ $desc }}</dd>
                        </div>
                    </div>
                    @endforeach
                </dl>

                <p class="mt-8">
                    <a href="{{ route('docs') }}" class="text-sm font-medium text-emerald-400 hover:text-emerald-300">
                        How SSH keys and deploys work →
                    </a>
                </p>
            </div>

            <div class="mt-12 lg:mt-0" aria-hidden="true">
                <div class="rounded-2xl border border-slate-700/60 bg-slate-900/80 p-6 sm:p-8">
                    <p class="text-xs font-medium uppercase tracking-wider text-slate-500 mb-6">At a glance</p>
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-stretch sm:justify-between sm:gap-3">
                        <div class="flex-1 rounded-xl border border-slate-700/80 bg-slate-950/50 px-4 py-4 text-center">
                            <p class="text-xs text-slate-500 mb-1">You</p>
                            <p class="text-sm font-medium text-slate-200">Browser or API</p>
                        </div>
                        <div class="hidden sm:flex flex-none items-center justify-center text-slate-600 select-none" aria-hidden="true">→</div>
                        <div class="flex-1 rounded-xl border border-slate-700/80 bg-slate-950/50 px-4 py-4 text-center">
                            <p class="text-xs text-slate-500 mb-1">sshship</p>
                            <p class="text-sm font-medium text-slate-200">Dashboard &amp; orchestration</p>
                        </div>
                        <div class="hidden sm:flex flex-none items-center justify-center text-slate-600 select-none" aria-hidden="true">→</div>
                        <div class="flex-1 rounded-xl border border-emerald-500/20 bg-emerald-500/5 px-4 py-4 text-center">
                            <p class="text-xs text-emerald-500/80 mb-1">Your infrastructure</p>
                            <p class="text-sm font-medium text-slate-200">Linux VPS</p>
                        </div>
                    </div>
                    <p class="mt-6 text-xs text-slate-500 leading-relaxed">
                        Connections to your server use the SSH keys you add in settings. That’s the same trust model as any remote admin tool — spelled out in the docs, not hidden in marketing fine print.
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- CTA --}}
<section class="relative border-t border-slate-800">
    <div class="pointer-events-none absolute inset-0 grid-bg opacity-40"></div>
    <div class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-emerald-500/30 to-transparent"></div>
    <div class="relative mx-auto max-w-3xl px-4 sm:px-6 lg:px-8 py-24 text-center">
        <h2 class="text-3xl sm:text-4xl font-bold text-slate-50 tracking-tight">
            Ready to take control of your deployments?
        </h2>
        <p class="mt-4 text-slate-400">
            Set up in minutes. No cloud account required.
        </p>
        <div class="mt-8 flex flex-col sm:flex-row items-center justify-center gap-4">
            @auth
                <a href="{{ route('dashboard') }}"
                   class="inline-flex items-center gap-2 rounded-xl bg-emerald-500 px-8 py-3.5 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors glow-emerald">
                    Open dashboard
                </a>
            @else
                <a href="{{ route('register') }}"
                   class="inline-flex items-center gap-2 rounded-xl bg-emerald-500 px-8 py-3.5 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors glow-emerald">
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
