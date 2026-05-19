@extends('layouts.app')

@section('title', $project->name)
@section('description', 'Project '.$project->name.' deployed via StackPilot to '.$project->server?->host.'.')

@section('breadcrumb')
    <a href="{{ route('projects.index') }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Projects</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-400">{{ $project->name }}</span>
@endsection

@section('topbar-actions')
    @if ($project->health_check_url)
        @php
            $hc = $project->health_check_status;
            $hcColor = match($hc) { 'up' => 'text-emerald-400 border-emerald-500/30 bg-emerald-500/10', 'down' => 'text-red-400 border-red-500/30 bg-red-500/10', default => 'text-slate-400 border-slate-700 bg-slate-800/50' };
            $hcDot   = match($hc) { 'up' => 'bg-emerald-400', 'down' => 'bg-red-400', default => 'bg-slate-500' };
        @endphp
        <button type="button" id="health-check-btn" data-project="{{ $project->id }}"
                class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors {{ $hcColor }}">
            <span id="health-dot" class="h-1.5 w-1.5 rounded-full {{ $hcDot }}"></span>
            <span id="health-label">{{ ucfirst($hc) }}</span>
        </button>
    @endif
    @if($canDeployProject ?? true)
        <button type="button"
                data-deploy-project="{{ $project->id }}"
                class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 010 1.972l-11.54 6.347a1.125 1.125 0 01-1.667-.986V5.653z" />
            </svg>
            Deploy now
        </button>
    @endif
    @if($canManageProject ?? true)
        <form method="POST" action="{{ route('projects.clone', $project) }}" class="inline">
            @csrf
            <button type="submit"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-800 hover:text-slate-100 transition-colors">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 0 1-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 0 1 1.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 0 0-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 0 1-1.125-1.125v-9.25m12 6.625v-1.875a3.375 3.375 0 0 0-3.375-3.375h-1.5a1.125 1.125 0 0 1-1.125-1.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H9.75"/></svg>
                Clone
            </button>
        </form>
        <a href="{{ route('projects.edit', $project) }}"
           class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-800 hover:text-slate-100 transition-colors">
            Edit
        </a>
    @endif
@endsection

@section('content')
<div class="w-full space-y-6">

    @if (session('error'))
        <div class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{{ session('error') }}</div>
    @endif

    @if ($project->load_balance_enabled && $limits->cannot('multi_server'))
        <div class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-200/95">
            Load balancing is on, but your current plan does not include it (Pro or Business required). Deployments are blocked until you
            <a href="{{ route('projects.edit', $project) }}" class="text-amber-100 underline hover:no-underline">turn off load balancing</a>
            or <a href="{{ route('pricing') }}" class="text-amber-100 underline hover:no-underline">upgrade</a>.
        </div>
    @endif

    {{-- Header --}}
    <div class="flex flex-wrap items-center gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">{{ $project->name }}</h1>
            <p class="mt-0.5 text-sm text-slate-400">
                <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium mr-2
                    {{ $project->deployment_type === \App\Models\Project::TYPE_GIT ? 'border-sky-500/30 bg-sky-500/10 text-sky-300' : 'border-violet-500/30 bg-violet-500/10 text-violet-300' }}">
                    {{ strtoupper($project->deployment_type) }}
                </span>
                {{ $project->server->name ?? 'Server #'.$project->server_id }}
                <span class="text-slate-600 mx-1">·</span>
                <code class="text-slate-400 text-xs">{{ $project->deploy_path }}</code>
            </p>
        </div>
    </div>

    <div class="grid lg:grid-cols-3 gap-6">

        {{-- Left: config panels --}}
        <div class="lg:col-span-2 space-y-5">

            {{-- Source --}}
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
                <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-4">Source</h2>
                @if ($project->deployment_type === \App\Models\Project::TYPE_GIT)
                    <dl class="space-y-2 text-sm">
                        <div class="flex flex-wrap items-baseline gap-2">
                            <dt class="text-xs text-slate-500 w-24 flex-shrink-0">Repository</dt>
                            <dd><code class="text-slate-200 text-xs">{{ $project->repo_url }}</code></dd>
                        </div>
                        <div class="flex flex-wrap items-baseline gap-2">
                            <dt class="text-xs text-slate-500 w-24 flex-shrink-0">Branch</dt>
                            <dd><code class="text-slate-200 text-xs">{{ $project->branch }}</code></dd>
                        </div>
                        <div class="flex flex-wrap items-baseline gap-2">
                            <dt class="text-xs text-slate-500 w-24 flex-shrink-0">Deploy key</dt>
                            <dd class="text-xs text-slate-400">{{ $project->git_deploy_key ? 'Configured (encrypted)' : 'None — uses server SSH key' }}</dd>
                        </div>
                    </dl>
                @else
                    <p class="text-sm text-slate-400">
                        Upload-based deployment.
                        @if ($project->upload_path) Latest artifact: <code class="text-slate-300 text-xs">{{ $project->upload_path }}</code>
                        @else No artifact uploaded yet. @endif
                    </p>
                    <div class="mt-4">
                        <form method="POST" action="{{ url('/api/v1/projects/'.$project->id.'/artifact') }}"
                              enctype="multipart/form-data" class="flex items-center gap-3">
                            @csrf
                            <label class="flex-1">
                                <input type="file" name="artifact" accept=".zip"
                                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-300 file:mr-3 file:rounded file:border-0 file:bg-slate-700 file:px-2.5 file:py-1 file:text-xs file:text-slate-200">
                            </label>
                            <button type="submit" class="flex-shrink-0 rounded-lg border border-slate-700 px-3 py-1.5 text-xs text-slate-200 hover:bg-slate-800 transition-colors">Upload .zip</button>
                        </form>
                    </div>
                @endif
            </div>

            {{-- Quick-access shortcut cards row --}}
            <div class="grid sm:grid-cols-3 gap-4">
                {{-- Cron jobs (starter+) --}}
                @if($limits->can('cron_jobs'))
                    <a href="{{ route('cron-jobs.index', $project) }}"
                       class="rounded-xl border border-slate-800 bg-slate-900/60 p-4 flex items-center justify-between hover:border-slate-700 transition-colors group">
                        <div>
                            <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Cron jobs</h2>
                            <p class="text-[11px] text-slate-500 mt-0.5">{{ $project->cronJobs()->count() }} scheduled</p>
                        </div>
                        <svg class="h-4 w-4 text-slate-600 group-hover:text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                    </a>
                @else
                    <a href="{{ route('pricing') }}"
                       class="rounded-xl border border-dashed border-slate-700 bg-slate-900/30 p-4 flex items-center justify-between hover:border-slate-600 transition-colors group opacity-60">
                        <div>
                            <h2 class="text-xs font-semibold text-slate-500 uppercase tracking-wider flex items-center gap-1.5">
                                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75"/><rect x="3" y="10.5" width="18" height="11.25" rx="2.25"/></svg>
                                Cron jobs
                            </h2>
                            <p class="text-[11px] text-slate-600 mt-0.5">Starter plan</p>
                        </div>
                        <svg class="h-4 w-4 text-slate-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                    </a>
                @endif

                {{-- Environments (pro+) --}}
                @if($limits->can('environments'))
                    <a href="{{ route('environments.index', $project) }}"
                       class="rounded-xl border border-slate-800 bg-slate-900/60 p-4 flex items-center justify-between hover:border-slate-700 transition-colors group">
                        <div>
                            <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Environments</h2>
                            <p class="text-[11px] text-slate-500 mt-0.5">{{ $project->environments()->count() }} configured</p>
                        </div>
                        <svg class="h-4 w-4 text-slate-600 group-hover:text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                    </a>
                @else
                    <a href="{{ route('pricing') }}"
                       class="rounded-xl border border-dashed border-slate-700 bg-slate-900/30 p-4 flex items-center justify-between hover:border-slate-600 transition-colors group opacity-60">
                        <div>
                            <h2 class="text-xs font-semibold text-slate-500 uppercase tracking-wider flex items-center gap-1.5">
                                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75"/><rect x="3" y="10.5" width="18" height="11.25" rx="2.25"/></svg>
                                Environments
                            </h2>
                            <p class="text-[11px] text-slate-600 mt-0.5">Pro plan</p>
                        </div>
                        <svg class="h-4 w-4 text-slate-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                    </a>
                @endif

                {{-- DB backups (pro+) --}}
                @if($limits->can('db_backups'))
                    <a href="{{ route('backups.index', $project) }}"
                       class="rounded-xl border border-slate-800 bg-slate-900/60 p-4 flex items-center justify-between hover:border-slate-700 transition-colors group">
                        <div>
                            <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">DB Backups</h2>
                            <p class="text-[11px] text-slate-500 mt-0.5">{{ $project->databaseBackups()->count() }} configured</p>
                        </div>
                        <svg class="h-4 w-4 text-slate-600 group-hover:text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                    </a>
                @else
                    <a href="{{ route('pricing') }}"
                       class="rounded-xl border border-dashed border-slate-700 bg-slate-900/30 p-4 flex items-center justify-between hover:border-slate-600 transition-colors group opacity-60">
                        <div>
                            <h2 class="text-xs font-semibold text-slate-500 uppercase tracking-wider flex items-center gap-1.5">
                                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75"/><rect x="3" y="10.5" width="18" height="11.25" rx="2.25"/></svg>
                                DB Backups
                            </h2>
                            <p class="text-[11px] text-slate-600 mt-0.5">Pro plan</p>
                        </div>
                        <svg class="h-4 w-4 text-slate-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                    </a>
                @endif

                {{-- Migration (pro+) --}}
                @if($limits->can('migration'))
                    <a href="{{ route('migrations.index', $project) }}"
                       class="rounded-xl border border-slate-800 bg-slate-900/60 p-4 flex items-center justify-between hover:border-slate-700 transition-colors group">
                        <div>
                            <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Migration</h2>
                            <p class="text-[11px] text-slate-500 mt-0.5">History, logs, and new runs</p>
                        </div>
                        <svg class="h-4 w-4 text-slate-600 group-hover:text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                    </a>
                @else
                    <a href="{{ route('pricing') }}"
                       class="rounded-xl border border-dashed border-slate-700 bg-slate-900/30 p-4 flex items-center justify-between hover:border-slate-600 transition-colors group opacity-60">
                        <div>
                            <h2 class="text-xs font-semibold text-slate-500 uppercase tracking-wider flex items-center gap-1.5">
                                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75"/><rect x="3" y="10.5" width="18" height="11.25" rx="2.25"/></svg>
                                Migration
                            </h2>
                            <p class="text-[11px] text-slate-600 mt-0.5">Pro plan</p>
                        </div>
                        <svg class="h-4 w-4 text-slate-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                    </a>
                @endif

                {{-- Compliance scanning (pro+) --}}
                @if($limits->can('compliance_scanning'))
                    <a href="{{ route('projects.compliance.index', $project) }}"
                       class="rounded-xl border border-slate-800 bg-slate-900/60 p-4 flex items-center justify-between hover:border-slate-700 transition-colors group">
                        <div>
                            <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Compliance</h2>
                            <p class="text-[11px] text-slate-500 mt-0.5">SBOM, licenses, and policy flags</p>
                        </div>
                        <svg class="h-4 w-4 text-slate-600 group-hover:text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                    </a>
                @else
                    <a href="{{ route('pricing') }}"
                       class="rounded-xl border border-dashed border-slate-700 bg-slate-900/30 p-4 flex items-center justify-between hover:border-slate-600 transition-colors group opacity-60">
                        <div>
                            <h2 class="text-xs font-semibold text-slate-500 uppercase tracking-wider flex items-center gap-1.5">
                                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75"/><rect x="3" y="10.5" width="18" height="11.25" rx="2.25"/></svg>
                                Compliance
                            </h2>
                            <p class="text-[11px] text-slate-600 mt-0.5">Pro plan</p>
                        </div>
                        <svg class="h-4 w-4 text-slate-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                    </a>
                @endif
            </div>

            {{-- Multi-server deploy (primary + attached; matches deploy pipeline) --}}
            @php $deployTargets = $project->deployServers(); @endphp
            @if ($deployTargets->count() > 1)
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
                <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-3">Deploy targets</h2>
                <p class="text-[11px] text-slate-500 mb-3">Every deploy runs in parallel across all servers below.</p>
                <div class="space-y-2">
                    @foreach ($deployTargets as $srv)
                    @php
                        $isPrimary = (int) $srv->id === (int) $project->server_id;
                        $isLbEntry = $project->load_balance_enabled && (int) $srv->id === (int) $project->load_balance_entry_server_id;
                    @endphp
                    <div class="flex items-center gap-3 rounded-lg border border-slate-800 bg-slate-950/50 px-3.5 py-2.5">
                        <span class="h-2 w-2 rounded-full shrink-0 {{ $isLbEntry ? 'bg-sky-400' : 'bg-emerald-400' }}"></span>
                        <div class="flex-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <p class="text-sm font-medium text-slate-200 truncate">{{ $srv->name }}</p>
                                @if ($isPrimary)
                                    <span class="text-[10px] font-medium uppercase tracking-wide text-slate-500 border border-slate-700 rounded px-1 py-0">Primary</span>
                                @endif
                                @if ($project->load_balance_enabled)
                                    @if ($isLbEntry)
                                        <span class="text-[10px] font-medium text-sky-300/90 border border-sky-500/30 bg-sky-500/10 rounded px-1 py-0">Balancer</span>
                                    @else
                                        <span class="text-[10px] font-medium text-slate-400 border border-slate-700 rounded px-1 py-0">Backend</span>
                                    @endif
                                @endif
                            </div>
                            <p class="text-[10px] text-slate-500">{{ $srv->ssh_user.'@'.$srv->host }}:{{ $srv->port }}</p>
                        </div>
                    </div>
                    @endforeach
                </div>
                <p class="mt-3 text-[11px] text-slate-600">Manage servers and load balancing in <a href="{{ route('projects.edit', $project) }}" class="text-indigo-400 hover:text-indigo-300">Project settings</a>.</p>
            </div>
            @endif

            @if ($project->load_balance_enabled && $project->loadBalanceEntryServer)
            <div class="rounded-xl border border-sky-500/20 bg-sky-500/5 p-5">
                <h2 class="text-xs font-semibold text-sky-300/90 uppercase tracking-wider mb-3">Load balancing</h2>
                <p class="text-[11px] text-slate-500 mb-4 leading-relaxed">
                    Public traffic should hit <strong class="text-slate-400">{{ $project->loadBalanceEntryServer->host }}</strong> (NGINX on this VPS proxies to backends). After deploy, DNS for <code class="text-slate-500">{{ $project->nginx_domain ?: 'your domain' }}</code> should point at the balancer.
                </p>
                @php
                    $lbEntryId = (int) $project->load_balance_entry_server_id;
                    $backendServers = $deployTargets->reject(fn ($s) => (int) $s->id === $lbEntryId)->values();
                @endphp

                @include('projects.partials.load-balancing-traffic-diagram', [
                    'interactive' => false,
                    'balancerServer' => $project->loadBalanceEntryServer,
                    'backendServers' => $backendServers,
                    'backendPort' => (int) ($project->load_balance_backend_port ?? 80),
                    'sticky' => (bool) $project->load_balance_sticky,
                ])
                <dl class="space-y-2 text-sm mt-4">
                    <div class="flex flex-wrap items-baseline gap-2">
                        <dt class="text-xs text-slate-500 w-28 flex-shrink-0">Balancer</dt>
                        <dd class="text-xs text-slate-200">{{ $project->loadBalanceEntryServer->name }} · <code class="text-slate-400">{{ $project->loadBalanceEntryServer->host }}</code></dd>
                    </div>
                    <div class="flex flex-wrap items-baseline gap-2">
                        <dt class="text-xs text-slate-500 w-28 flex-shrink-0">Backends</dt>
                        <dd class="text-xs text-slate-300">
                            @foreach ($backendServers as $b)
                                <span class="inline-block mr-2 mb-1"><code class="text-slate-400">{{ $b->host }}</code></span>
                            @endforeach
                        </dd>
                    </div>
                    <div class="flex flex-wrap items-baseline gap-2">
                        <dt class="text-xs text-slate-500 w-28 flex-shrink-0">Backend port</dt>
                        <dd><code class="text-xs text-slate-300">{{ $project->load_balance_backend_port ?? 80 }}</code></dd>
                    </div>
                    <div class="flex flex-wrap items-baseline gap-2">
                        <dt class="text-xs text-slate-500 w-28 flex-shrink-0">Sticky sessions</dt>
                        <dd class="text-xs text-slate-400">{{ $project->load_balance_sticky ? 'On (ip_hash)' : 'Off' }}</dd>
                    </div>
                </dl>
            </div>
            @endif

            {{-- Environment Variables --}}
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden" id="env-vars-panel">
                <div class="border-b border-slate-800 px-5 py-3 flex items-center justify-between">
                    <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Environment variables</h2>
                    <div class="flex items-center gap-3">
                        <button type="button" onclick="importEnvFromServer(this)"
                                class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-[11px] font-medium text-slate-200 hover:bg-slate-700 transition-colors">
                            Load from server `.env`
                        </button>
                        <span class="text-[11px] text-slate-500">Written to your app’s <code class="text-slate-400">.env</code> on the server before every deploy</span>
                    </div>
                </div>

                <div id="env-list" class="divide-y divide-slate-800/60">
                    @forelse ($project->envVars()->orderBy('key')->get() as $var)
                        <div class="env-row flex items-center gap-3 px-5 py-2.5" data-id="{{ $var->id }}">
                            <code class="w-40 flex-shrink-0 text-xs text-sky-300 font-mono truncate">{{ $var->key }}</code>
                            <div class="flex-1 relative">
                                <input type="password" value="{{ $var->value }}" data-id="{{ $var->id }}"
                                       class="env-val-input w-full rounded border border-slate-700 bg-slate-950 px-2.5 py-1.5 font-mono text-xs text-slate-200 outline-none focus:border-emerald-500 transition">
                            </div>
                            <button type="button" onclick="toggleEnvReveal(this)" title="Show/hide"
                                    class="text-slate-600 hover:text-slate-300 transition-colors flex-shrink-0">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            </button>
                            <button type="button" onclick="saveEnvVar({{ $var->id }}, this)" title="Save"
                                    class="text-slate-600 hover:text-emerald-400 transition-colors flex-shrink-0">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                            </button>
                            <button type="button" onclick="deleteEnvVar({{ $var->id }}, this)" title="Delete"
                                    class="text-slate-600 hover:text-red-400 transition-colors flex-shrink-0">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    @empty
                        <div id="env-empty" class="px-5 py-6 text-center text-xs text-slate-500">No environment variables yet.</div>
                    @endforelse
                </div>

                <div class="border-t border-slate-800 px-5 py-3">
                    <form id="add-env-form" class="flex items-center gap-2">
                        @csrf
                        <input id="new-env-key" type="text" placeholder="KEY" maxlength="255"
                               class="w-36 rounded border border-slate-700 bg-slate-950 px-2.5 py-1.5 font-mono text-xs text-slate-200 placeholder-slate-600 uppercase outline-none focus:border-emerald-500 transition">
                        <input id="new-env-val" type="text" placeholder="value"
                               class="flex-1 rounded border border-slate-700 bg-slate-950 px-2.5 py-1.5 font-mono text-xs text-slate-200 placeholder-slate-600 outline-none focus:border-emerald-500 transition">
                        <button type="submit"
                                class="flex-shrink-0 rounded bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                            Add
                        </button>
                    </form>
                    <p id="env-error" class="mt-1.5 text-xs text-red-400 hidden"></p>
                </div>
            </div>

            {{-- Build commands --}}
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
                <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-4">Build pipeline</h2>
                @php $commands = $project->build_commands ?? []; @endphp
                @if (empty($commands))
                    <p class="text-sm text-slate-500">No build commands configured. <a href="{{ route('projects.edit', $project) }}" class="text-emerald-400 hover:text-emerald-300">Add some.</a></p>
                @else
                    <ol class="space-y-2">
                        @foreach ($commands as $i => $cmd)
                            <li class="flex items-start gap-3">
                                <span class="flex-shrink-0 mt-0.5 h-5 w-5 rounded-full bg-slate-800 flex items-center justify-center text-[11px] text-slate-500">{{ $i + 1 }}</span>
                                <code class="text-xs text-slate-200 font-mono break-all">{{ $cmd }}</code>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>

            {{-- NGINX + SSL --}}
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">NGINX &amp; SSL</h2>
                    <div class="flex items-center gap-2">
                        @if ($project->nginx_enabled)
                            <span class="inline-flex items-center gap-1 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2 py-0.5 text-[11px] font-medium text-emerald-300">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>NGINX
                            </span>
                        @endif
                        @if ($project->ssl_enabled)
                            <span class="inline-flex items-center gap-1 rounded-full border border-sky-500/30 bg-sky-500/10 px-2 py-0.5 text-[11px] font-medium text-sky-300">
                                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/></svg>
                                SSL
                            </span>
                        @endif
                        @if (!$project->nginx_enabled && !$project->ssl_enabled)
                            <span class="inline-flex items-center rounded-full border border-slate-700 px-2 py-0.5 text-[11px] font-medium text-slate-500">Disabled</span>
                        @endif
                    </div>
                </div>
                @if ($project->nginx_enabled)
                    <dl class="space-y-2 text-sm">
                        <div class="flex flex-wrap items-baseline gap-2">
                            <dt class="text-xs text-slate-500 w-20 flex-shrink-0">Domain</dt>
                            <dd><code class="text-slate-200 text-xs">{{ $project->nginx_domain }}</code></dd>
                        </div>
                        <div class="flex flex-wrap items-baseline gap-2">
                            <dt class="text-xs text-slate-500 w-20 flex-shrink-0">Config</dt>
                            <dd class="text-xs text-slate-400">{{ $project->nginx_config ? 'Custom' : 'Auto-generated' }}</dd>
                        </div>
                        @if ($project->ssl_enabled)
                        <div class="flex flex-wrap items-baseline gap-2">
                            <dt class="text-xs text-slate-500 w-20 flex-shrink-0">SSL email</dt>
                            <dd class="text-xs text-slate-400">{{ $project->ssl_email ?: 'No email (unsafe)' }}</dd>
                        </div>
                        @php $sslStatus = $project->sslStatus(); $sslDays = $project->sslDaysRemaining(); @endphp
                        <div class="flex flex-wrap items-baseline gap-2">
                            <dt class="text-xs text-slate-500 w-20 flex-shrink-0">Cert expiry</dt>
                            <dd class="flex items-center gap-2">
                                @if ($sslStatus === 'valid')
                                    <span id="ssl-badge" class="inline-flex items-center gap-1 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2 py-0.5 text-[11px] font-medium text-emerald-300">
                                        ✓ Valid · {{ $sslDays }}d left
                                    </span>
                                @elseif ($sslStatus === 'expiring')
                                    <span id="ssl-badge" class="inline-flex items-center gap-1 rounded-full border border-amber-500/40 bg-amber-500/10 px-2 py-0.5 text-[11px] font-medium text-amber-300">
                                        ⚠ Expiring soon · {{ $sslDays }}d left
                                    </span>
                                @elseif ($sslStatus === 'expired')
                                    <span id="ssl-badge" class="inline-flex items-center gap-1 rounded-full border border-red-500/40 bg-red-500/10 px-2 py-0.5 text-[11px] font-medium text-red-300">
                                        ✗ Expired
                                    </span>
                                @else
                                    <span id="ssl-badge" class="text-xs text-slate-500">Not checked yet</span>
                                @endif
                                @if ($project->ssl_checked_at)
                                    <span class="text-[10px] text-slate-600">Checked {{ $project->ssl_checked_at->diffForHumans() }}</span>
                                @endif
                            </dd>
                        </div>
                        <div class="flex gap-2 mt-2">
                            <button type="button" id="ssl-check-btn" onclick="sslCheck()"
                                    class="rounded border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs text-slate-300 hover:bg-slate-700 transition-colors">
                                Check certificate
                            </button>
                            <button type="button" id="ssl-renew-btn" onclick="sslRenew()"
                                    class="rounded border border-amber-500/40 bg-amber-500/10 px-3 py-1.5 text-xs text-amber-300 hover:bg-amber-400/10 transition-colors">
                                Renew now (certbot)
                            </button>
                        </div>
                        <div id="ssl-output" class="hidden mt-2 rounded bg-slate-950 border border-slate-800 p-3 font-mono text-[11px] text-slate-400 max-h-32 overflow-y-auto whitespace-pre-wrap"></div>
                        @endif
                    </dl>
                @else
                    <p class="text-xs text-slate-500">Not configured. <a href="{{ route('projects.edit', $project) }}" class="text-emerald-400 hover:text-emerald-300">Enable in settings.</a></p>
                @endif
            </div>

            {{-- Webhook --}}
            @if ($project->deployment_type === \App\Models\Project::TYPE_GIT)
                <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
                    <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-4">Git webhooks</h2>
                    @if (!$project->webhook_secret)
                        <p class="text-sm text-slate-500">No webhook secret configured.</p>
                    @else
                        <div class="space-y-4">
                            {{-- GitHub --}}
                            <div class="space-y-1.5">
                                <div class="flex items-center gap-2">
                                    <svg class="h-4 w-4 text-slate-400" viewBox="0 0 24 24" fill="currentColor"><path d="M12 0C5.37 0 0 5.37 0 12c0 5.31 3.435 9.795 8.205 11.385.6.105.825-.255.825-.57 0-.285-.015-1.23-.015-2.235-3.015.555-3.795-.735-4.035-1.41-.135-.345-.72-1.41-1.23-1.695-.42-.225-1.02-.78-.015-.795.945-.015 1.62.87 1.845 1.23 1.08 1.815 2.805 1.305 3.495.99.105-.78.42-1.305.765-1.605-2.67-.3-5.46-1.335-5.46-5.925 0-1.305.465-2.385 1.23-3.225-.12-.3-.54-1.53.12-3.18 0 0 1.005-.315 3.3 1.23.96-.27 1.98-.405 3-.405s2.04.135 3 .405c2.295-1.56 3.3-1.23 3.3-1.23.66 1.65.24 2.88.12 3.18.765.84 1.23 1.905 1.23 3.225 0 4.605-2.805 5.625-5.475 5.925.435.375.81 1.095.81 2.22 0 1.605-.015 2.895-.015 3.3 0 .315.225.69.825.57A12.02 12.02 0 0024 12c0-6.63-5.37-12-12-12z"/></svg>
                                    <span class="text-xs font-medium text-slate-300">GitHub</span>
                                </div>
                                <code class="block rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-200 break-all">{{ url('/api/v1/webhooks/github/'.$project->id) }}</code>
                                <p class="text-[11px] text-slate-500">Content type: <code>application/json</code> · Secret: the value shown at project creation · Event: <code>push</code></p>
                            </div>
                            {{-- GitLab --}}
                            <div class="space-y-1.5">
                                <div class="flex items-center gap-2">
                                    <svg class="h-4 w-4 text-orange-400" viewBox="0 0 24 24" fill="currentColor"><path d="M23.955 13.587l-1.342-4.135-2.664-8.189a.455.455 0 00-.867 0L16.418 9.45H7.582L4.918 1.263a.455.455 0 00-.867 0L1.386 9.45.044 13.587a.924.924 0 00.331 1.03L12 23.054l11.625-8.436a.924.924 0 00.33-1.031"/></svg>
                                    <span class="text-xs font-medium text-slate-300">GitLab</span>
                                </div>
                                <code class="block rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-200 break-all">{{ url('/api/v1/webhooks/gitlab/'.$project->id) }}</code>
                                <p class="text-[11px] text-slate-500">Trigger: <code>Push events</code> · Secret token: the value shown at project creation</p>
                            </div>
                        </div>
                    @endif
                </div>

                {{-- CI / GitHub Actions integration --}}
                <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-3">
                    <div class="flex items-center justify-between">
                        <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">GitHub Actions / CI</h2>
                        <a href="{{ route('tokens.index') }}" class="text-[11px] text-emerald-400 hover:text-emerald-300 transition-colors">
                            Manage tokens →
                        </a>
                    </div>
                    <p class="text-[11px] text-slate-500">Add this workflow to <code>.github/workflows/deploy.yml</code> and set <code>STACKPILOT_TOKEN</code> as a repository secret:</p>
                    @php
                        $deployUrl = url('/api/v1/projects/'.$project->id.'/deployments');
                        $viewBase  = url('/projects/'.$project->id.'/deployments/');
                        $branch    = $project->branch ?? 'main';
                    @endphp
                    <div class="relative">
                        <pre class="rounded-lg bg-slate-950 border border-slate-800 px-4 py-3 text-[10px] font-mono text-slate-300 overflow-x-auto leading-relaxed" id="ci-yaml">name: Deploy

on:
  push:
    branches: [ {{ $branch }} ]

jobs:
  deploy:
    runs-on: ubuntu-latest
    steps:
      - name: Trigger StackPilot deployment
        run: |
          set -euo pipefail

          RESPONSE=$(curl -sf -X POST \
            "{{ $deployUrl }}" \
            -H "Authorization: Bearer $@{{ secrets.STACKPILOT_TOKEN }}" \
            -H "Accept: application/json")
          echo "Deployment queued: $RESPONSE"
          ID=$(echo "$RESPONSE" | jq -r '.id')
          echo "View: {{ $viewBase }}${ID}"</pre>
                        <button type="button" data-copy-ci-yaml
                                class="absolute top-2 right-2 rounded border border-slate-700 bg-slate-900 px-2 py-1 text-[10px] text-slate-400 hover:text-slate-200 transition-colors">
                            Copy
                        </button>
                    </div>
                </div>
            @endif
        </div>

        {{-- Right sidebar --}}
        <div class="space-y-5">

            {{-- Health check --}}
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
                <div class="border-b border-slate-800 px-4 py-3 flex items-center justify-between">
                    <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Health check</h2>
                    @if ($project->health_check_url)
                        <button type="button" id="manual-health-btn" data-project="{{ $project->id }}"
                                class="text-[11px] text-emerald-400 hover:text-emerald-300 transition-colors">
                            Check now
                        </button>
                    @endif
                </div>
                <div class="px-4 py-4 space-y-3">
                    @if ($project->health_check_url)
                        @php
                            $st = $project->health_check_status;
                            $stColor = match($st) { 'up' => 'text-emerald-400', 'down' => 'text-red-400', default => 'text-slate-400' };
                            $dotColor = match($st) { 'up' => 'bg-emerald-400 animate-pulse', 'down' => 'bg-red-400', default => 'bg-slate-500' };
                        @endphp
                        <div class="flex items-center gap-2">
                            <span id="status-dot" class="h-2.5 w-2.5 rounded-full flex-shrink-0 {{ $dotColor }}"></span>
                            <span id="status-text" class="text-sm font-medium {{ $stColor }}">{{ ucfirst($st) }}</span>
                        </div>
                        <div>
                            <p class="text-[11px] text-slate-500">URL</p>
                            <code class="text-xs text-slate-300 break-all">{{ $project->health_check_url }}</code>
                        </div>
                        @if ($project->health_check_checked_at)
                        <div>
                            <p class="text-[11px] text-slate-500">Last checked</p>
                            <p class="text-xs text-slate-400" id="health-checked-at">{{ $project->health_check_checked_at->diffForHumans() }}</p>
                        </div>
                        @endif
                    @else
                        <p class="text-xs text-slate-500">No health check URL set.</p>
                        <a href="{{ route('projects.edit', $project) }}" class="text-xs text-emerald-400 hover:text-emerald-300">Configure one →</a>
                    @endif
                </div>
            </div>

            {{-- Recent deployments --}}
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
                <div class="border-b border-slate-800 px-4 py-3">
                    <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Recent deployments</h2>
                </div>
                @php $deployments = $project->deployments()->latest('id')->take(8)->get(); @endphp
                @if ($deployments->isEmpty())
                    <div class="px-4 py-8 text-center">
                        <p class="text-xs text-slate-500">No deployments yet.</p>
                        <p class="text-xs text-slate-600 mt-1">Click "Deploy now" above.</p>
                    </div>
                @else
                    <ul class="divide-y divide-slate-800/60">
                        @foreach ($deployments as $d)
                            @php $sc = match($d->status) { \App\Models\Deployment::STATUS_SUCCESS => 'text-emerald-400', \App\Models\Deployment::STATUS_FAILED => 'text-red-400', \App\Models\Deployment::STATUS_RUNNING => 'text-sky-400', default => 'text-slate-500' }; @endphp
                            <li class="flex items-center justify-between gap-2 px-4 py-2.5 hover:bg-slate-800/30 transition-colors">
                                <a href="{{ route('deployments.show', [$project->id, $d->id]) }}" class="flex items-center gap-2 text-xs text-slate-300 hover:text-slate-100 transition-colors min-w-0">
                                    <span>#{{ $d->id }}</span>
                                    @if ($d->is_rollback)<span class="text-amber-400 text-[10px]">↩</span>@endif
                                    @if ($d->deployed_sha)
                                        <code class="text-[10px] text-slate-500 font-mono">{{ substr($d->deployed_sha, 0, 7) }}</code>
                                    @endif
                                    <span class="text-slate-600">{{ $d->created_at->diffForHumans() }}</span>
                                </a>
                                <div class="flex items-center gap-2 shrink-0">
                                    <span class="text-[11px] font-medium {{ $sc }}">{{ $d->status }}</span>
                                    @if ($d->status === \App\Models\Deployment::STATUS_SUCCESS && $d->deployed_sha && $project->deployment_type === 'git')
                                        @if($limits->can('rollback'))
                                            <button type="button"
                                                    onclick="rollbackTo({{ $d->id }})"
                                                    class="rounded border border-amber-700/40 px-1.5 py-0.5 text-[10px] text-amber-400 hover:bg-amber-500/10 transition-colors">
                                                ↩
                                            </button>
                                        @else
                                            <a href="{{ route('pricing') }}" title="Upgrade to Starter to use rollback"
                                               class="rounded border border-slate-700 px-1.5 py-0.5 text-[10px] text-slate-600 cursor-not-allowed">
                                                🔒
                                            </a>
                                        @endif
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <div class="border-t border-slate-800/60 px-4 py-2.5">
                        <a href="{{ route('deployments.index') }}" class="text-xs text-slate-400 hover:text-slate-200 transition-colors">View all deployments →</a>
                    </div>
                @endif
            </div>

            @if($limits->can('ssh_terminal'))
            <div class="rounded-xl border border-red-500/20 bg-red-500/5 overflow-hidden">
                <div class="border-b border-red-500/15 px-4 py-3">
                    <h2 class="text-xs font-semibold text-red-300/90 uppercase tracking-wider">Danger zone</h2>
                    <p class="text-[11px] text-slate-500 mt-1">Deletes everything <em>inside</em> your deploy path — not the folder itself. Irreversible.</p>
                </div>
                <div class="px-4 py-4 space-y-3">
                    @if (session('clear_deploy_output'))
                        <pre class="rounded-lg bg-slate-950 border border-slate-800 p-3 text-[10px] font-mono text-slate-400 whitespace-pre-wrap break-words max-h-40 overflow-y-auto">{{ session('clear_deploy_output') }}</pre>
                    @endif
                    <form method="POST" action="{{ route('projects.clear-deploy', $project) }}" class="space-y-3"
                          onsubmit="return confirm('Remove all files and subfolders inside ' + @json($project->deploy_path) + '? This cannot be undone.');">
                        @csrf
                        <div>
                            <label for="clear_deploy_confirmation" class="block text-[11px] text-slate-500 mb-1">Type project name to confirm</label>
                            <p class="text-xs font-mono text-slate-300 mb-1">{{ $project->name }}</p>
                            <input type="text" name="confirmation" id="clear_deploy_confirmation" value="{{ old('confirmation') }}"
                                   autocomplete="off" required
                                   class="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-slate-100 placeholder-slate-600 focus:border-red-500/50 focus:outline-none"
                                   placeholder="Project name">
                            @error('confirmation')
                                <p class="text-[11px] text-red-400 mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                        <button type="submit"
                                class="w-full rounded-lg border border-red-500/40 bg-red-500/10 px-3 py-2 text-xs font-semibold text-red-200 hover:bg-red-500/20 transition-colors">
                            Clear deploy directory
                        </button>
                    </form>
                    <p class="text-[10px] text-slate-600 leading-relaxed">Paths with spaces or unusual characters are blocked here — use <a href="{{ route('servers.terminal', $project->server) }}" class="text-slate-500 hover:text-slate-300 underline">Terminal</a> instead.</p>
                </div>
            </div>
            @endif
        </div>

    </div>
</div>

<script>
(function () {
    const PROJECT_ID = {{ $project->id }};
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    // ── Rollback ─────────────────────────────────────────────────────────────
    async function rollbackTo(deploymentId) {
        if (!confirm('Roll back to deployment #' + deploymentId + '? A new deployment will be queued at that SHA.')) return;
        const res = await fetch(`/projects/${PROJECT_ID}/deployments/${deploymentId}/rollback`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
        });
        const data = await res.json();
        if (res.ok) {
            window.location.href = data.view_url;
        } else {
            window.showToast(data.error || 'Rollback failed.', { variant: 'error' });
        }
    }
    window.rollbackTo = rollbackTo;

    // ── Env vars ────────────────────────────────────────────────────────────
    function toggleEnvReveal(btn) {
        const input = btn.closest('.env-row').querySelector('input');
        input.type = input.type === 'password' ? 'text' : 'password';
    }
    window.toggleEnvReveal = toggleEnvReveal;

    async function saveEnvVar(id, btn) {
        const row   = btn.closest('.env-row');
        const input = row.querySelector('input');
        try {
            await axios.put(`/projects/${PROJECT_ID}/env-vars/${id}`, { value: input.value });
            input.classList.add('border-emerald-500');
            setTimeout(() => input.classList.remove('border-emerald-500'), 1200);
        } catch (e) {
            window.showToast(e.response?.data?.message || 'Save failed.', { variant: 'error' });
        }
    }
    window.saveEnvVar = saveEnvVar;

    async function deleteEnvVar(id, btn) {
        if (!confirm('Delete this variable?')) return;
        try {
            await axios.delete(`/projects/${PROJECT_ID}/env-vars/${id}`);
            const row = btn.closest('.env-row');
            row.remove();
            if (!document.querySelector('.env-row')) {
                const empty = document.getElementById('env-empty');
                if (empty) empty.classList.remove('hidden');
            }
        } catch (e) {
            window.showToast(e.response?.data?.message || 'Delete failed.', { variant: 'error' });
        }
    }
    window.deleteEnvVar = deleteEnvVar;

    async function importEnvFromServer(btn) {
        const original = btn?.textContent || 'Load from server `.env`';
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Loading...';
        }
        try {
            const res = await axios.post(`/projects/${PROJECT_ID}/env-vars/import`, {}, {
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            });
            if (res?.data?.ok) {
                window.location.reload();
                return;
            }
            window.showToast(res?.data?.message || 'Import failed.', { variant: 'error' });
        } catch (e) {
            const msg = e?.response?.data?.message || e?.message || 'Import failed.';
            window.showToast(msg, { variant: 'error' });
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.textContent = original;
            }
        }
    }
    window.importEnvFromServer = importEnvFromServer;

    document.getElementById('add-env-form')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const key   = document.getElementById('new-env-key').value.trim().toUpperCase();
        const value = document.getElementById('new-env-val').value;
        const err   = document.getElementById('env-error');
        err.classList.add('hidden');

        if (!key) { err.textContent = 'Key is required.'; err.classList.remove('hidden'); return; }

        try {
            const res = await axios.post(`/projects/${PROJECT_ID}/env-vars`, { key, value });
            document.getElementById('env-empty')?.remove();
            const list = document.getElementById('env-list');
            list.insertAdjacentHTML('beforeend', `
                <div class="env-row flex items-center gap-3 px-5 py-2.5" data-id="${res.data.id}">
                    <code class="w-40 flex-shrink-0 text-xs text-sky-300 font-mono truncate">${key}</code>
                    <div class="flex-1 relative">
                        <input type="password" value="${value}" data-id="${res.data.id}"
                               class="env-val-input w-full rounded border border-slate-700 bg-slate-950 px-2.5 py-1.5 font-mono text-xs text-slate-200 outline-none focus:border-emerald-500 transition">
                    </div>
                    <button type="button" onclick="toggleEnvReveal(this)" class="text-slate-600 hover:text-slate-300 transition-colors flex-shrink-0">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    </button>
                    <button type="button" onclick="saveEnvVar(${res.data.id}, this)" class="text-slate-600 hover:text-emerald-400 transition-colors flex-shrink-0">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                    </button>
                    <button type="button" onclick="deleteEnvVar(${res.data.id}, this)" class="text-slate-600 hover:text-red-400 transition-colors flex-shrink-0">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>`);
            document.getElementById('new-env-key').value = '';
            document.getElementById('new-env-val').value = '';
        } catch (e) {
            err.textContent = e.response?.data?.errors?.key?.[0] || e.response?.data?.message || 'Error.';
            err.classList.remove('hidden');
        }
    });

    // ── Health check ─────────────────────────────────────────────────────────
    async function runHealthCheck() {
        const btn = document.getElementById('manual-health-btn') || document.getElementById('health-check-btn');
        if (btn) btn.textContent = 'Checking…';
        try {
            const res = await axios.post(`/projects/${PROJECT_ID}/health-check`);
            const { status } = res.data;
            updateHealthUI(status);
            if (btn) btn.textContent = 'Check now';
        } catch (e) {
            if (btn) btn.textContent = 'Check now';
        }
    }

    function updateHealthUI(status) {
        const dot    = document.getElementById('status-dot');
        const text   = document.getElementById('status-text');
        const topDot = document.getElementById('health-dot');
        const topLbl = document.getElementById('health-label');
        const ts     = document.getElementById('health-checked-at');

        const colors = {
            up:      { dot: 'bg-emerald-400 animate-pulse', text: 'text-emerald-400' },
            down:    { dot: 'bg-red-400',                   text: 'text-red-400'     },
            unknown: { dot: 'bg-slate-500',                 text: 'text-slate-400'   },
        };
        const c = colors[status] || colors.unknown;

        if (dot)    { dot.className    = `h-2.5 w-2.5 rounded-full flex-shrink-0 ${c.dot}`; }
        if (text)   { text.className   = `text-sm font-medium ${c.text}`; text.textContent = status.charAt(0).toUpperCase() + status.slice(1); }
        if (topDot) { topDot.className = `h-1.5 w-1.5 rounded-full ${c.dot}`; }
        if (topLbl) { topLbl.textContent = status.charAt(0).toUpperCase() + status.slice(1); }
        if (ts)     { ts.textContent   = 'just now'; }
    }

    document.getElementById('manual-health-btn')?.addEventListener('click', runHealthCheck);
    document.getElementById('health-check-btn')?.addEventListener('click',  runHealthCheck);

    // ── SSL check / renew ─────────────────────────────────────────────────────
    const SSL_CHECK_URL  = '{{ route('ssl.check',  $project) }}';
    const SSL_RENEW_URL  = '{{ route('ssl.renew',  $project) }}';
    const sslOutput = document.getElementById('ssl-output');

    async function sslCheck() {
        const btn = document.getElementById('ssl-check-btn');
        if (btn) { btn.disabled = true; btn.textContent = 'Checking…'; }
        sslOutput?.classList.add('hidden');
        try {
            const res  = await axios.post(SSL_CHECK_URL);
            const data = res.data;
            const badge = document.getElementById('ssl-badge');
            if (badge && data.ok) {
                const colMap = { valid: 'text-emerald-300 border-emerald-500/30 bg-emerald-500/10', expiring: 'text-amber-300 border-amber-500/40 bg-amber-500/10', expired: 'text-red-300 border-red-500/40 bg-red-500/10' };
                const col   = colMap[data.status] || '';
                badge.className = `inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-medium ${col}`;
                badge.textContent = data.status === 'valid'
                    ? `✓ Valid · ${data.days}d left`
                    : data.status === 'expiring'
                    ? `⚠ Expiring · ${data.days}d left`
                    : '✗ Expired';
            }
            if (sslOutput) {
                sslOutput.textContent = data.ok
                    ? `Expires: ${data.expires_at}\nDays remaining: ${data.days}\nStatus: ${data.status}`
                    : `Error: ${data.error}`;
                sslOutput.classList.remove('hidden');
            }
        } catch (e) {
            if (sslOutput) { sslOutput.textContent = e.response?.data?.error || e.message; sslOutput.classList.remove('hidden'); }
        }
        if (btn) { btn.disabled = false; btn.textContent = 'Check certificate'; }
    }

    async function sslRenew() {
        if (!confirm('Run certbot renew on the server? This may cause a brief service interruption.')) return;
        const btn = document.getElementById('ssl-renew-btn');
        if (btn) { btn.disabled = true; btn.textContent = 'Renewing…'; }
        if (sslOutput) { sslOutput.classList.add('hidden'); }
        try {
            const res = await axios.post(SSL_RENEW_URL);
            if (sslOutput) { sslOutput.textContent = res.data.output || '(no output)'; sslOutput.classList.remove('hidden'); }
        } catch (e) {
            if (sslOutput) { sslOutput.textContent = e.response?.data?.error || e.message; sslOutput.classList.remove('hidden'); }
        }
        if (btn) { btn.disabled = false; btn.textContent = 'Renew now (certbot)'; }
    }

    window.sslCheck = sslCheck;
    window.sslRenew = sslRenew;
})();
</script>
@endsection
