@extends('layouts.app')
@section('title', 'Dashboard')
@section('description', 'Overview of your StackPilot servers, projects, and recent deployments.')

@section('breadcrumb')
    <span class="text-slate-400 text-sm">Dashboard</span>
@endsection

@section('topbar-actions')
    <a href="{{ route('projects.create') }}"
       class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
        + Deploy project
    </a>
@endsection

@section('content')
<div class="w-full space-y-6">

    {{-- Greeting --}}
    <div>
        <h1 class="text-xl font-semibold text-slate-50">
            Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 18 ? 'afternoon' : 'evening') }},
            {{ explode(' ', auth()->user()->name)[0] }}
        </h1>
        <p class="mt-1 text-sm text-slate-400">Here's what's happening across your infrastructure.</p>
    </div>

    @include('partials.onboarding-checklist')

    {{-- KPI bar --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        @php
            $kpis = [
                ['label' => 'Servers',      'value' => $servers->count(),         'color' => 'text-slate-50',    'sub' => 'connected'],
                ['label' => 'Projects',     'value' => $projects->count(),         'color' => 'text-sky-300',    'sub' => 'configured'],
                ['label' => 'Today',        'value' => $deploymentsToday,          'color' => 'text-slate-50',   'sub' => 'deployments'],
                ['label' => 'Succeeded',    'value' => $successToday,              'color' => 'text-emerald-300','sub' => 'today'],
                ['label' => 'Failed',       'value' => $failedToday,               'color' => 'text-red-300',    'sub' => 'today'],
                ['label' => 'Health up',    'value' => $healthUp.' / '.$projects->count(), 'color' => 'text-emerald-300','sub' => 'projects'],
            ];
        @endphp
        @foreach ($kpis as $kpi)
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 px-4 py-3.5">
                <p class="text-[11px] font-medium text-slate-500 uppercase tracking-wider">{{ $kpi['label'] }}</p>
                <p class="mt-1 text-2xl font-bold {{ $kpi['color'] }}">{{ $kpi['value'] }}</p>
                <p class="text-[10px] text-slate-600 mt-0.5">{{ $kpi['sub'] }}</p>
            </div>
        @endforeach
    </div>

    <div class="grid lg:grid-cols-3 gap-6">

        {{-- Recent deployments --}}
        <div class="lg:col-span-2 rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden flex flex-col">
            <div class="flex items-center justify-between px-5 py-3.5 border-b border-slate-800">
                <h2 class="text-sm font-semibold text-slate-200">Recent deployments</h2>
                <a href="{{ route('deployments.index') }}" class="text-xs text-slate-400 hover:text-slate-200 transition-colors">View all →</a>
            </div>
            @if ($recentDeployments->isEmpty())
                <div class="flex-1 flex flex-col items-center justify-center py-12 text-center px-5">
                    <div class="h-10 w-10 rounded-full border border-sky-500/20 bg-sky-500/10 flex items-center justify-center mb-3">
                        <svg class="h-5 w-5 text-sky-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 010 1.972l-11.54 6.347a1.125 1.125 0 01-1.667-.986V5.653z" />
                        </svg>
                    </div>
                    <p class="text-sm text-slate-300">No deployments yet</p>
                    <p class="mt-1 text-xs text-slate-500 max-w-[16rem]">Create a project and ship your first build to see runs here.</p>
                    <a href="{{ route('projects.create') }}" class="mt-3 inline-flex rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">Create a project</a>
                </div>
            @else
                <div class="overflow-x-auto flex-1">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-800 text-[11px] text-slate-500 uppercase tracking-wider">
                                <th class="px-5 py-3 text-left">#</th>
                                <th class="px-5 py-3 text-left">Project</th>
                                <th class="px-5 py-3 text-left">Status</th>
                                <th class="px-5 py-3 text-left">SHA</th>
                                <th class="px-5 py-3 text-left">When</th>
                                <th class="px-5 py-3 text-left">Dur.</th>
                                <th class="px-5 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/50">
                            @foreach ($recentDeployments as $d)
                                @php
                                    $sc = match($d->status) {
                                        \App\Models\Deployment::STATUS_SUCCESS => 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300',
                                        \App\Models\Deployment::STATUS_FAILED  => 'border-red-500/30 bg-red-500/10 text-red-300',
                                        \App\Models\Deployment::STATUS_RUNNING => 'border-sky-500/30 bg-sky-500/10 text-sky-300',
                                        default => 'border-slate-700 bg-slate-800/40 text-slate-400',
                                    };
                                @endphp
                                <tr class="hover:bg-slate-800/20 transition-colors">
                                    <td class="px-5 py-2.5 text-xs text-slate-500 font-mono">#{{ $d->id }}</td>
                                    <td class="px-5 py-2.5 text-xs font-medium text-slate-200">{{ $d->project?->name ?? '—' }}</td>
                                    <td class="px-5 py-2.5">
                                        <span class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] font-medium {{ $sc }}">
                                            @if ($d->status === 'running')
                                                <span class="h-1.5 w-1.5 rounded-full bg-sky-400 animate-pulse"></span>
                                            @endif
                                            {{ $d->status }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-2.5 font-mono text-[11px] text-slate-500">
                                        {{ $d->deployed_sha ? substr($d->deployed_sha,0,7) : '—' }}
                                    </td>
                                    <td class="px-5 py-2.5 text-xs text-slate-400">{{ $d->created_at->diffForHumans() }}</td>
                                    <td class="px-5 py-2.5 text-xs text-slate-400">{{ $d->duration() ?? '—' }}</td>
                                    <td class="px-5 py-2.5 text-right">
                                        <a href="{{ route('deployments.show', [$d->project_id, $d->id]) }}"
                                           class="text-[11px] text-slate-500 hover:text-slate-200 transition-colors">View →</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Right column --}}
        <div class="space-y-5">

            {{-- Servers + metrics --}}
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
                <div class="flex items-center justify-between px-5 py-3.5 border-b border-slate-800">
                    <h2 class="text-sm font-semibold text-slate-200">Servers</h2>
                    <a href="{{ route('servers.create') }}" class="text-xs text-slate-400 hover:text-slate-200 transition-colors">+ Add</a>
                </div>
                @if ($servers->isEmpty())
                    <div class="px-5 py-8 text-center">
                        <p class="text-sm text-slate-300">No servers yet</p>
                        <p class="mt-1 text-xs text-slate-500">Connect a VPS over SSH to start deploying.</p>
                        <a href="{{ route('servers.create') }}" class="mt-3 inline-flex text-xs font-medium text-sky-400 hover:text-sky-300">Add a server →</a>
                    </div>
                @else
                    <ul class="divide-y divide-slate-800/60">
                        @foreach ($servers as $srv)
                            @php $m = $srv->latestMetric; @endphp
                            <li class="px-5 py-3.5 hover:bg-slate-800/20 transition-colors">
                                <div class="flex items-center justify-between mb-1.5">
                                    <a href="{{ route('servers.show', $srv) }}"
                                       class="text-sm font-medium text-slate-200 hover:text-emerald-300 transition-colors">
                                        {{ $srv->name }}
                                    </a>
                                    <span class="text-[11px] text-slate-500 font-mono">{{ $srv->host }}</span>
                                </div>
                                @if ($m)
                                    <div class="grid grid-cols-3 gap-2 text-[10px]">
                                        @foreach (['CPU' => $m->cpu_percent ?? 0, 'RAM' => $m->ramPercent(), 'Disk' => $m->diskPercent()] as $label => $pct)
                                            @php $pct = round($pct, 0); $color = $pct >= 85 ? 'bg-red-500' : ($pct >= 60 ? 'bg-amber-500' : 'bg-emerald-500'); @endphp
                                            <div>
                                                <div class="flex justify-between text-slate-500 mb-0.5">
                                                    <span>{{ $label }}</span><span>{{ $pct }}%</span>
                                                </div>
                                                <div class="h-1 rounded-full bg-slate-800 overflow-hidden">
                                                    <div class="h-1 rounded-full {{ $color }}" style="width:{{ min($pct,100) }}%"></div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="text-[11px] text-slate-600">No metrics yet</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            {{-- Project health --}}
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
                <div class="flex items-center justify-between px-5 py-3.5 border-b border-slate-800">
                    <h2 class="text-sm font-semibold text-slate-200">Project health</h2>
                    <a href="{{ route('projects.index') }}" class="text-xs text-slate-400 hover:text-slate-200 transition-colors">All →</a>
                </div>
                @if ($projects->isEmpty())
                    <div class="px-5 py-8 text-center">
                        <p class="text-sm text-slate-300">No projects yet</p>
                        <p class="mt-1 text-xs text-slate-500">Point sshship at Git or a .zip and define your pipeline.</p>
                        <a href="{{ route('projects.create') }}" class="mt-3 inline-flex text-xs font-medium text-sky-400 hover:text-sky-300">Create a project →</a>
                    </div>
                @else
                    <ul class="divide-y divide-slate-800/60">
                        @foreach ($projects->take(6) as $project)
                            @php
                                $dot = match($project->health_check_status) {
                                    \App\Models\Project::HEALTH_UP   => 'bg-emerald-400',
                                    \App\Models\Project::HEALTH_DOWN => 'bg-red-400',
                                    default => 'bg-slate-600',
                                };
                                $lastDeploy = $project->deployments->first();
                            @endphp
                            <li class="flex items-center justify-between px-5 py-2.5 hover:bg-slate-800/20 transition-colors">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="h-2 w-2 rounded-full {{ $dot }} shrink-0"></span>
                                    <a href="{{ route('projects.show', $project) }}"
                                       class="text-xs font-medium text-slate-200 hover:text-emerald-300 transition-colors truncate">
                                        {{ $project->name }}
                                    </a>
                                </div>
                                @if ($lastDeploy)
                                    @php
                                        $tc = match($lastDeploy->status) {
                                            'success' => 'text-emerald-400', 'failed' => 'text-red-400',
                                            'running' => 'text-sky-400', default => 'text-slate-500'
                                        };
                                    @endphp
                                    <span class="text-[11px] {{ $tc }} shrink-0 ml-2">{{ $lastDeploy->status }}</span>
                                @else
                                    <span class="text-[11px] text-slate-600">never</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

        </div>
    </div>

    {{-- Quick actions --}}
    <div class="grid sm:grid-cols-4 gap-3">
        @php
            $actions = [
                ['href' => route('projects.create'),  'label' => 'New project',   'icon' => 'M12 4.5v15m7.5-7.5h-15', 'color' => 'border-emerald-800/60 hover:bg-emerald-500/5'],
                ['href' => route('servers.create'),   'label' => 'Add server',    'icon' => 'M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2', 'color' => 'border-sky-800/60 hover:bg-sky-500/5'],
                ['href' => route('tokens.index'),     'label' => 'API tokens',    'icon' => 'M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z', 'color' => 'border-slate-700 hover:bg-slate-800/50'],
                ['href' => route('audit.index'),      'label' => 'Audit log',     'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 'color' => 'border-slate-700 hover:bg-slate-800/50'],
            ];
        @endphp
        @foreach ($actions as $action)
            <a href="{{ $action['href'] }}"
               class="flex items-center gap-3 rounded-xl border px-4 py-3.5 text-sm font-medium text-slate-300 transition-colors {{ $action['color'] }}">
                <svg class="h-4 w-4 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $action['icon'] }}" />
                </svg>
                {{ $action['label'] }}
            </a>
        @endforeach
    </div>

</div>
@endsection
