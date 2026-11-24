@extends('layouts.app')
@section('title', 'Dashboard')
@section('description', 'Overview of your sshship servers, projects, and recent deployments.')

@section('breadcrumb')
    <span class="text-slate-400 text-sm">{{ __('Dashboard') }}</span>
@endsection

@section('topbar-actions')
    @if (($servers->count() ?? 0) === 0)
        <a href="{{ route('servers.create') }}" class="btn-primary-sm">
            {{ __('Add server') }}
        </a>
    @elseif (($projects->count() ?? 0) === 0)
        <a href="{{ route('projects.create') }}" class="btn-primary-sm">
            {{ __('Create project') }}
        </a>
    @else
        <a href="{{ route('projects.create') }}" class="btn-primary-sm">
            {{ __('New project') }}
        </a>
    @endif
@endsection

@section('content')
<div class="w-full space-y-6">

    {{-- Greeting --}}
    <div>
        <h1 class="text-xl font-semibold text-slate-50">
            Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 18 ? 'afternoon' : 'evening') }},
            {{ explode(' ', auth()->user()->name)[0] }}
        </h1>
        <p class="mt-1 text-sm text-slate-400">{{ __('Your servers, projects, and recent deploys in one place.') }}</p>
    </div>

    @include('partials.onboarding-checklist')

    {{-- KPI bar --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        @php
            $kpis = [
                ['label' => 'Servers',      'value' => $servers->count(),         'color' => 'text-slate-50',    'sub' => 'connected'],
                ['label' => 'Projects',     'value' => $projects->count(),         'color' => 'text-sky-300',    'sub' => 'configured'],
                ['label' => 'Today',        'value' => $deploymentsToday,          'color' => 'text-slate-50',   'sub' => 'deploys'],
                ['label' => 'Succeeded',    'value' => $successToday,              'color' => 'text-emerald-300','sub' => 'today'],
                ['label' => 'Failed',       'value' => $failedToday,               'color' => 'text-red-300',    'sub' => 'today'],
                ['label' => 'Healthy',      'value' => $healthUp.' / '.$projects->count(), 'color' => 'text-emerald-300','sub' => 'projects'],
            ];
        @endphp
        @foreach ($kpis as $kpi)
            <div class="panel px-4 py-3.5">
                <p class="text-[11px] font-medium text-slate-500 uppercase tracking-wider">{{ $kpi['label'] }}</p>
                <p class="mt-1 text-2xl font-bold {{ $kpi['color'] }}">{{ $kpi['value'] }}</p>
                <p class="text-[10px] text-slate-600 mt-0.5">{{ $kpi['sub'] }}</p>
            </div>
        @endforeach
    </div>

    @if ($servers->isEmpty() && $projects->isEmpty())
        {{-- Skip noisy empty KPI meaning until first resources exist — already covered by onboarding --}}
    @endif

    <div class="grid lg:grid-cols-3 gap-6">

        {{-- Recent deployments --}}
        <div class="lg:col-span-2 rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden flex flex-col">
            <div class="flex items-center justify-between px-5 py-3.5 border-b border-slate-800">
                <h2 class="text-sm font-semibold text-slate-200">{{ __('Recent deployments') }}</h2>
                <a href="{{ route('deployments.index') }}" class="text-xs text-slate-400 hover:text-slate-200 transition-colors">{{ __('View all →') }}</a>
            </div>
            @if ($recentDeployments->isEmpty())
                <div class="flex-1 flex flex-col items-center justify-center py-12 text-center px-5">
                    <div class="h-10 w-10 rounded-full border border-sky-500/20 bg-sky-500/10 flex items-center justify-center mb-3">
                        <svg class="h-5 w-5 text-sky-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 010 1.972l-11.54 6.347a1.125 1.125 0 01-1.667-.986V5.653z" />
                        </svg>
                    </div>
                    <p class="text-sm text-slate-300">{{ __('No deployments yet') }}</p>
                    <p class="mt-1 text-xs text-slate-500 max-w-[16rem]">{{ __('Create a project and ship your first build to see runs here.') }}</p>
                    <a href="{{ route('projects.create') }}" class="mt-3 inline-flex btn-primary-sm">{{ __('Create a project') }}</a>
                </div>
            @else
                <div class="overflow-x-auto flex-1">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-800 text-[11px] text-slate-500 uppercase tracking-wider">
                                <th class="px-5 py-3 text-left">#</th>
                                <th class="px-5 py-3 text-left">{{ __('Project') }}</th>
                                <th class="px-5 py-3 text-left">{{ __('Status') }}</th>
                                <th class="px-5 py-3 text-left">{{ __('Commit') }}</th>
                                <th class="px-5 py-3 text-left">{{ __('When') }}</th>
                                <th class="px-5 py-3 text-left">{{ __('Duration') }}</th>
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
                                    $statusLabel = match($d->status) {
                                        \App\Models\Deployment::STATUS_SUCCESS => 'Succeeded',
                                        \App\Models\Deployment::STATUS_FAILED  => 'Failed',
                                        \App\Models\Deployment::STATUS_RUNNING => 'Running',
                                        default => ucfirst((string) $d->status),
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
                                            {{ $statusLabel }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-2.5 font-mono text-[11px] text-slate-500">
                                        {{ $d->deployed_sha ? substr($d->deployed_sha,0,7) : '—' }}
                                    </td>
                                    <td class="px-5 py-2.5 text-xs text-slate-400">{{ $d->created_at->diffForHumans() }}</td>
                                    <td class="px-5 py-2.5 text-xs text-slate-400">{{ $d->duration() ?? '—' }}</td>
                                    <td class="px-5 py-2.5 text-right">
                                        <a href="{{ route('deployments.show', [$d->project_id, $d->id]) }}"
                                           class="text-[11px] text-slate-500 hover:text-slate-200 transition-colors">{{ __('View →') }}</a>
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
                    <h2 class="text-sm font-semibold text-slate-200">{{ __('Servers') }}</h2>
                    <a href="{{ route('servers.create') }}" class="text-xs text-slate-400 hover:text-slate-200 transition-colors">{{ __('+ Add') }}</a>
                </div>
                @if ($servers->isEmpty())
                    <div class="px-5 py-8 text-center">
                        <p class="text-sm text-slate-300">{{ __('No servers yet') }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ __('Connect a VPS over SSH to start deploying.') }}</p>
                        <a href="{{ route('servers.create') }}" class="mt-3 inline-flex text-xs font-medium text-sky-400 hover:text-sky-300">{{ __('Add a server →') }}</a>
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
                                    <p class="text-[11px] text-slate-600">{{ __('No metrics yet') }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            {{-- Project health --}}
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
                <div class="flex items-center justify-between px-5 py-3.5 border-b border-slate-800">
                    <h2 class="text-sm font-semibold text-slate-200">{{ __('Project health') }}</h2>
                    <a href="{{ route('projects.index') }}" class="text-xs text-slate-400 hover:text-slate-200 transition-colors">{{ __('All →') }}</a>
                </div>
                @if ($projects->isEmpty())
                    <div class="px-5 py-8 text-center">
                        <p class="text-sm text-slate-300">{{ __('No projects yet') }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ __('Point sshship at Git or a .zip and define your pipeline.') }}</p>
                        <a href="{{ route('projects.create') }}" class="mt-3 inline-flex text-xs font-medium text-sky-400 hover:text-sky-300">{{ __('Create a project →') }}</a>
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
                                        $lastLabel = match($lastDeploy->status) {
                                            'success' => 'Succeeded',
                                            'failed' => 'Failed',
                                            'running' => 'Running',
                                            default => ucfirst((string) $lastDeploy->status),
                                        };
                                    @endphp
                                    <span class="text-[11px] {{ $tc }} shrink-0 ml-2">{{ $lastLabel }}</span>
                                @else
                                    <span class="text-[11px] text-slate-600">{{ __('No deploys yet') }}</span>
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
                ['href' => route('projects.create'),  'label' => 'New project',   'icon' => 'M12 4.5v15m7.5-7.5h-15'],
                ['href' => route('servers.create'),   'label' => 'Add server',    'icon' => 'M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2'],
                ['href' => route('docs'),             'label' => 'Docs',          'icon' => 'M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25'],
                ['href' => route('support.index'),    'label' => 'Get help',      'icon' => 'M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9 5.25h.008v.008H12v-.008z'],
            ];
        @endphp
        @foreach ($actions as $action)
            <a href="{{ $action['href'] }}"
               @if(($action['href'] ?? '') === route('docs')) target="_blank" rel="noopener" @endif
               class="panel flex items-center gap-3 px-4 py-3.5 text-sm font-medium text-slate-300 transition-colors hover:border-slate-600 hover:bg-slate-900/80">
                <svg class="h-4 w-4 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $action['icon'] }}" />
                </svg>
                {{ $action['label'] }}
            </a>
        @endforeach
    </div>

</div>
@endsection
