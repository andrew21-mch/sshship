@extends('layouts.marketing')

@section('title', 'sshship — deploy to your VPS without DevOps drama')
@section('description', 'Connect your VPS over SSH and deploy apps in minutes. Run commands, manage servers, and optionally monitor and view logs — without complex DevOps tools.')

@section('content')

{{-- Hero: top-aligned so content sits under the nav instead of vertically centered --}}
<section class="relative isolate overflow-hidden w-full flex items-start pt-10 pb-6 sm:pt-12 sm:pb-8 lg:pt-14 lg:pb-10">
    {{-- Background effects --}}
    <div class="absolute inset-0 grid-bg opacity-90"></div>
    <div class="pointer-events-none absolute -top-40 left-1/2 -translate-x-1/2 h-[420px] w-[640px] sm:h-[500px] sm:w-[900px] rounded-full bg-emerald-500/8 blur-3xl"></div>
    <div class="pointer-events-none absolute top-1/3 -right-40 h-72 w-72 rounded-full bg-indigo-500/10 blur-3xl hidden sm:block"></div>

    <div class="relative mx-auto max-w-7xl px-5 sm:px-6 lg:px-8 w-full">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-8 xl:gap-10 lg:items-stretch">
            {{-- Copy / CTAs --}}
            <div class="lg:col-span-7 text-center lg:text-left min-w-0">
                <div class="mb-4 sm:mb-5 inline-flex items-center rounded-full border border-emerald-500/30 bg-emerald-500/10 px-4 py-1.5 text-[11px] sm:text-xs text-emerald-300 gap-2">
                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                    VPS-first deploys over SSH
                </div>

                <h1 class="mx-auto lg:mx-0 max-w-[22rem] sm:max-w-4xl lg:max-w-none text-[2.05rem] leading-[1.12] sm:text-5xl sm:leading-[1.08] xl:text-6xl xl:leading-[1.06] font-bold tracking-tight text-slate-50">
                    Deploy to your VPS in minutes
                    <span class="block sm:inline text-emerald-400">without DevOps drama</span>
                </h1>

                <p class="mx-auto lg:mx-0 mt-5 sm:mt-7 max-w-[26rem] sm:max-w-2xl text-base sm:text-lg text-slate-400 leading-relaxed">
                    sshship.cloud connects to your servers over SSH and gives you a clean way to deploy, run commands, and manage apps from one place.
                    <span class="text-slate-300">Your apps run on your VPS</span> — not Kubernetes.
                </p>

                <div class="mt-6 flex items-center justify-center lg:justify-start">
                    <a href="https://saasbrowser.com/en/saas/1485030/sshship"
                       target="_blank"
                       rel="noopener"
                       class="inline-flex items-center rounded-xl border border-slate-800 bg-slate-900/60 px-4 py-3 hover:border-slate-700 hover:bg-slate-900 transition-colors">
                        <img src="https://files.saasbrowser.com/l6fy24da1cwum82nqmrsrkzaqz00"
                             alt="sshship - SaaS database verified badge"
                             width="260"
                             height="173"
                             loading="lazy"
                             class="h-16 sm:h-20 w-auto opacity-90 hover:opacity-100 transition-opacity" />
                    </a>
                </div>

                <div class="mt-8 sm:mt-10 flex flex-col sm:flex-row items-stretch sm:items-center justify-center lg:justify-start gap-3 sm:gap-4">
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
            </div>

            {{-- Animated terminal (wider column) --}}
            <div class="lg:col-span-5 w-full max-w-lg mx-auto lg:max-w-none min-w-0 lg:flex lg:flex-col">
                <div class="rounded-2xl border border-slate-700/60 bg-slate-900/90 shadow-2xl shadow-emerald-500/[0.07] ring-1 ring-slate-700/40 overflow-hidden backdrop-blur-sm lg:flex-1 lg:flex lg:flex-col lg:min-h-0"
                     data-home-hero-terminal
                     aria-hidden="true">
                    <div class="flex items-center gap-2 border-b border-slate-800 px-3 py-2.5">
                        <span class="h-2.5 w-2.5 rounded-full bg-red-500/80"></span>
                        <span class="h-2.5 w-2.5 rounded-full bg-yellow-500/80"></span>
                        <span class="h-2.5 w-2.5 rounded-full bg-emerald-500/80"></span>
                        <span class="ml-2 text-[10px] text-slate-500 font-mono truncate">bash — monitoring &amp; ops</span>
                    </div>
                    <div class="p-3 sm:p-4 flex flex-col flex-1 min-h-[320px] sm:min-h-[440px] lg:min-h-[520px]">
                        {{-- Scrollback: commands + output stack here --}}
                        <div data-terminal-scroll
                             class="flex-1 min-h-[200px] sm:min-h-[280px] max-h-[240px] sm:max-h-[360px] lg:max-h-[400px] lg:min-h-[240px] overflow-y-auto overflow-x-hidden overscroll-contain rounded-lg border border-slate-800/70 bg-slate-950/75 p-2.5 sm:p-3 shadow-inner shadow-black/20 [scrollbar-width:thin] [scrollbar-color:rgba(71,85,105,0.6)_transparent]">
                            <div data-terminal-history class="font-mono text-[10px] sm:text-xs leading-relaxed"></div>
                        </div>
                        {{-- Active prompt (typing) --}}
                        <div class="shrink-0 mt-3 pt-3 border-t border-slate-800/80">
                            <div class="flex flex-wrap items-baseline gap-x-0.5 gap-y-0.5 font-mono text-[10px] sm:text-xs">
                                <span class="text-indigo-400/90 shrink-0 select-none">user@prod</span><span class="text-slate-600 select-none">:</span><span class="text-sky-400/80 select-none">~</span><span class="text-slate-500 select-none">$ </span>
                                <span data-terminal-cmd class="text-slate-200 break-all min-h-[1.15em]"></span><span data-terminal-cursor class="inline-block w-1.5 h-3.5 sm:h-4 bg-emerald-400/90 ml-0.5 rounded-sm animate-pulse shrink-0 align-middle" aria-hidden="true"></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- Feature grid --}}
<section class="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 pt-4 pb-16 sm:pt-6 sm:pb-20 lg:pt-8 lg:pb-24" id="features">
    <div class="text-center mb-12 sm:mb-14">
        <h2 class="text-3xl sm:text-4xl font-bold text-slate-50 tracking-tight">
            Observability and deploys in one place
        </h2>
        <p class="mt-4 text-slate-400 max-w-xl mx-auto">
            Watch CPU, memory, and disk; get alerted before users notice — then trigger builds and inspect every run from the same app.
        </p>
    </div>

    <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
        @php
            $features = [
                [
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />',
                    'title' => 'Metrics & alerts',
                    'desc'  => 'On Starter+: scheduled checks over SSH (CPU, RAM, disk) and optional log rules. Notify by email, Slack, or Discord — see trends in the dashboard before things break.',
                    'color' => 'indigo',
                ],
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
                @elseif($feature['color'] === 'indigo') bg-indigo-500/15 text-indigo-400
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
                    <strong class="text-slate-200">sshship</strong> hosts monitoring and orchestration: sign-in, teams, billing, metrics history, and the credentials you store with us.
                    Workloads run <strong class="text-slate-200">on the VPS you connect</strong> — we don’t host your application data or runtime on our side.
                </p>

                <dl class="mt-8 space-y-5">
                    @foreach([
                        ['Health you can see', 'Resource metrics and optional log alerts surface issues early — with Slack, Discord, or email when something crosses the line.'],
                        ['One pipeline for Git and uploads', 'Prepare on your server, then run your build commands in order — same flow whether you use Git or a .zip.'],
                        ['Reliable runs & full logs', 'Deploys are tracked end-to-end; stdout and stderr are saved so you can audit what shipped and when.'],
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
                        Monitoring, alerts, and deploys in the docs →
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
                            <p class="text-sm font-medium text-slate-200">Monitoring &amp; deploys</p>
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
    <div class="pointer-events-none absolute inset-0 grid-bg opacity-75"></div>
    <div class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-emerald-500/30 to-transparent"></div>
    <div class="relative mx-auto max-w-3xl px-4 sm:px-6 lg:px-8 py-24 text-center">
        <h2 class="text-3xl sm:text-4xl font-bold text-slate-50 tracking-tight">
            Ready to watch your stack and ship with confidence?
        </h2>
        <p class="mt-4 text-slate-400">
            Connect a VPS in minutes. No cloud vendor lock-in — your servers, your data.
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
