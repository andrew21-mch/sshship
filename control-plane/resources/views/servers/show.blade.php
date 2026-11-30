@extends('layouts.app')
@section('title', $server->name)

@section('breadcrumb')
    <a href="{{ route('servers.index') }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Servers</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-300">{{ $server->name }}</span>
@endsection

@section('topbar-actions')
    @if(($canOperateServer ?? true) && $limits->can('log_viewer'))
        <a href="{{ route('servers.logs', $server) }}"
           class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-800 transition-colors">
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/></svg>
            Logs
        </a>
    @else
        <a href="{{ route('pricing') }}" title="{{ $limits->upgradeMessage('log_viewer') }}"
           class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-500 cursor-not-allowed opacity-60">
            <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75"/><rect x="3" y="10.5" width="18" height="11.25" rx="2.25"/></svg>
            Logs
        </a>
    @endif

    @if(($canOperateServer ?? true) && $limits->can('server_files'))
        <a href="{{ route('servers.files', $server) }}"
           class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-800 transition-colors">
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75V12A2.25 2.25 0 0 1 4.5 9.75h15A2.25 2.25 0 0 1 21.75 12v.75m-8.69-3.44-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 9v.75m18 3v.75a2.25 2.25 0 0 1-2.25 2.25h-5.379a1.5 1.5 0 0 1-1.06-.44l-2.122-2.12m0 0-1.94 1.939a1.5 1.5 0 0 0 0 2.122l1.939 1.94"/></svg>
            Files
        </a>
    @else
        <a href="{{ route('pricing') }}" title="{{ $limits->upgradeMessage('server_files') }}"
           class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-500 cursor-not-allowed opacity-60">
            <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75"/><rect x="3" y="10.5" width="18" height="11.25" rx="2.25"/></svg>
            Files
        </a>
    @endif

    @if(($canOperateServer ?? true) && $limits->can('ssh_terminal'))
        <a href="{{ route('servers.terminal', $server) }}"
           class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-700 transition-colors">
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 7.5l3 2.25-3 2.25m4.5 0h3m-9 8.25h13.5A2.25 2.25 0 0 0 21 18V6a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 6v12a2.25 2.25 0 0 0 2.25 2.25Z"/></svg>
            Terminal
        </a>
    @else
        <a href="{{ route('pricing') }}" title="{{ $limits->upgradeMessage('ssh_terminal') }}"
           class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-medium text-slate-500 cursor-not-allowed opacity-60">
            <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75"/><rect x="3" y="10.5" width="18" height="11.25" rx="2.25"/></svg>
            Terminal
        </a>
    @endif

    @if($canManageServer ?? true)
        <a href="{{ route('servers.edit', $server) }}"
           class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-800 transition-colors">
            Edit
        </a>
    @endif
@endsection

@section('content')
@php
    $obsUrl = rtrim((string) config('stackpilot.observatory_url'), '/');
    $obsConfigured = $obsUrl !== '';
    $obsServerBase = '/servers/'.$server->public_id;
@endphp
<div class="w-full space-y-6">

    @if (session('prompt_test_ssh'))
        <div class="panel border-sky-500/30 bg-sky-500/5 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm font-medium text-sky-100">Next: verify SSH</p>
                <p class="mt-0.5 text-xs text-slate-400">Confirm we can reach this VPS before you create a project.</p>
            </div>
            <button type="button" onclick="testSsh()" class="btn-primary-sm">
                Test SSH now
            </button>
        </div>
    @endif

    @if (session('error'))
        <div class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{{ session('error') }}</div>
    @endif

    {{-- Header --}}
    <div class="flex flex-wrap items-center gap-4 justify-between">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">{{ $server->name }}</h1>
            <p class="mt-0.5 text-sm text-slate-400 font-mono">{{ $server->ssh_user.'@'.$server->host }}:{{ $server->port }}</p>
            @php
                $providerLabel = app(\App\Services\ServerProviderDetector::class)->label($server->provider);
            @endphp
            <p class="mt-1 text-xs text-slate-500">
                Provider:
                <span class="text-slate-300">{{ $providerLabel }}</span>
                @if($server->provider_source === 'detected')
                    <span class="text-slate-600">(auto-detected)</span>
                @elseif(! $server->provider)
                    <span class="text-slate-600">(not set — edit server to choose one)</span>
                @endif
            </p>
            @if(filled(trim((string) ($server->ssh_known_hosts ?? ''))))
                <p class="mt-1 text-[11px] text-sky-400/90">SSH host key pinning enabled</p>
            @endif
        </div>
        <div class="flex items-center gap-2">
            <button id="ssh-test-btn"
                    onclick="testSsh()"
                    class="btn-secondary-sm {{ session('prompt_test_ssh') ? 'ring-2 ring-sky-500/40 border-sky-500/50' : '' }}">
                <span class="h-2 w-2 rounded-full bg-slate-500" id="ssh-dot"></span>
                Test SSH
            </button>
            <span id="ssh-status" class="text-xs text-slate-500 hidden"></span>
        </div>
    </div>

    @if($limits->can('ssh_terminal') && ! empty($quickCommandItems))
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-3.5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Quick commands</h2>
                <p class="text-[11px] text-slate-500 mt-0.5">Allow-listed actions on this server (same SSH user as deploys). Reload may need passwordless sudo or root.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach($quickCommandItems as $qc)
                    <button type="button" data-quick-action="{{ $qc['key'] }}"
                            title="{{ e($qc['tooltip'] ?? $qc['label']) }}"
                            onclick="runServerQuickCommand(@js($qc['key']))"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-800/80 px-3 py-1.5 text-xs font-medium text-slate-200 hover:bg-slate-800 transition-colors disabled:opacity-50 disabled:pointer-events-none">
                        {{ $qc['label'] }}
                    </button>
                @endforeach
            </div>
        </div>
        <div id="quick-cmd-panel" class="hidden px-5 py-3 border-t border-slate-800/80">
            <p id="quick-cmd-meta" class="text-[11px] text-slate-500 mb-2"></p>
            <pre id="quick-cmd-output" class="max-h-56 overflow-auto rounded-lg border border-slate-800 bg-slate-950 p-3 text-xs font-mono text-slate-300 whitespace-pre-wrap break-all"></pre>
        </div>
    </div>
    @endif

    {{-- Metric gauges --}}
    @php
        $m = $latestMetric;
        $cpu  = $m ? round($m->cpu_percent ?? 0, 1) : null;
        $ram  = $m ? $m->ramPercent() : null;
        $swap = $m ? $m->swapPercent() : null;
        $disk = $m ? $m->diskPercent() : null;
        $hasSwap = $m && ($m->swap_total_mb ?? 0) > 0;
        $gaugeColor = fn (float $pct): string => $pct >= 85 ? '#ef4444' : ($pct >= 60 ? '#f59e0b' : '#22c55e');
    @endphp

    {{-- Metrics section — Observatory is the primary charts UI --}}
    @if($limits->cannot('metrics'))
        @include('partials.plan-gate', [
            'feature'     => 'metrics',
            'label'       => 'Server Metrics',
            'description' => 'Monitor CPU, RAM, disk, and load average over time with live charts.',
        ])
    @else
        @if($obsConfigured)
        <div class="rounded-xl border border-sky-500/25 bg-sky-500/5 px-5 py-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-sm font-semibold text-slate-100">Observatory</p>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Charts, runtime, alert rules, systemd watches, and monitoring setup live in Observatory.
                        @if($latestMetric)
                            Latest: CPU {{ round($latestMetric->cpu_percent ?? 0, 1) }}% · RAM {{ $latestMetric->ramPercent() }}%
                        @else
                            No samples yet — collect in Observatory or below, then open the timeline.
                        @endif
                    </p>
                </div>
                <a href="{{ route('observatory.handoff', ['next' => $obsServerBase.'?range=24h']) }}"
                   class="btn-primary shrink-0">
                    Open Observatory →
                </a>
            </div>
            <div class="flex flex-wrap gap-2 text-[11px]">
                <a href="{{ route('observatory.handoff', ['next' => $obsServerBase.'?range=24h#rules']) }}"
                   class="rounded-lg border border-slate-700/80 bg-slate-950/40 px-2.5 py-1 text-slate-300 hover:border-sky-500/40 hover:text-sky-300">Alert rules</a>
                <a href="{{ route('observatory.handoff', ['next' => $obsServerBase.'?range=24h#watches']) }}"
                   class="rounded-lg border border-slate-700/80 bg-slate-950/40 px-2.5 py-1 text-slate-300 hover:border-sky-500/40 hover:text-sky-300">systemd watches</a>
                <a href="{{ route('observatory.handoff', ['next' => $obsServerBase.'?range=24h#setup']) }}"
                   class="rounded-lg border border-slate-700/80 bg-slate-950/40 px-2.5 py-1 text-slate-300 hover:border-sky-500/40 hover:text-sky-300">Setup wizard</a>
                <a href="{{ route('observatory.handoff', ['next' => $obsServerBase.'?range=24h#log-alerts']) }}"
                   class="rounded-lg border border-slate-700/80 bg-slate-950/40 px-2.5 py-1 text-slate-300 hover:border-sky-500/40 hover:text-sky-300">Log alerts</a>
            </div>
            @if($latestMetric === null)
                <button id="collect-btn" type="button" onclick="collectNow()" class="btn-secondary-sm">
                    Collect metrics now
                </button>
                <p id="collect-msg" class="text-xs hidden"></p>
            @endif
        </div>
        @endif
    @endif

    @if($limits->can('metrics') && $latestMetric === null && ! $obsConfigured)
    <div class="rounded-xl border border-dashed border-slate-700 bg-slate-900/40 px-6 py-10 text-center">
        <p class="text-sm font-medium text-slate-300 mb-1">No metrics collected yet</p>
        <p class="text-xs text-slate-500 mb-4">
            Metrics are collected automatically every minute when the scheduler is running.<br>
            Click below to collect right now, or start the scheduler:
            <code class="ml-1 rounded bg-slate-800 px-1.5 py-0.5 text-slate-300">php artisan schedule:work</code>
        </p>
        <button id="collect-btn" onclick="collectNow()"
                class="btn-primary">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
            </svg>
            Collect metrics now
        </button>
        <p id="collect-msg" class="mt-3 text-xs hidden"></p>
    </div>
    @elseif($limits->can('metrics') && $latestMetric !== null && ! $obsConfigured)
    {{-- Legacy Blade charts only when Observatory is not configured --}}
    <div class="grid sm:grid-cols-3 gap-4">
        {{-- CPU --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
            <div class="flex items-center justify-between mb-3">
                <p class="text-xs font-medium text-slate-400">CPU usage</p>
                @if ($m->load_avg)
                    <span class="text-[11px] text-slate-500">load {{ $m->load_avg }}</span>
                @endif
            </div>
            <span class="text-3xl font-bold text-slate-50" id="val-cpu">{{ $cpu }}%</span>
            <div class="mt-3 h-2 rounded-full bg-slate-800 overflow-hidden">
                <div class="h-2 rounded-full transition-all" id="bar-cpu"
                     style="width:{{ min($cpu,100) }}%; background:{{ $gaugeColor($cpu) }}"></div>
            </div>
        </div>

        {{-- RAM --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
            <div class="flex items-center justify-between mb-3">
                <p class="text-xs font-medium text-slate-400">RAM usage</p>
                <span class="text-[11px] text-slate-500" id="val-ram-abs">
                    {{ number_format($m->ram_used_mb) }} / {{ number_format($m->ram_total_mb) }} MB
                </span>
            </div>
            <span class="text-3xl font-bold text-slate-50" id="val-ram">{{ $ram }}%</span>
            <p class="mt-1 text-[10px] text-slate-600">Excludes reclaimable cache (matches <code class="text-slate-500">MemAvailable</code>)</p>
            <div class="mt-3 h-2 rounded-full bg-slate-800 overflow-hidden">
                <div class="h-2 rounded-full transition-all" id="bar-ram"
                     style="width:{{ min($ram,100) }}%; background:{{ $gaugeColor($ram) }}"></div>
            </div>
            @if($hasSwap)
            <div class="mt-3 pt-3 border-t border-slate-800" id="swap-block">
                <div class="flex items-center justify-between mb-2">
                    <p class="text-[11px] font-medium text-slate-500">Swap usage</p>
                    <span class="text-[11px] text-slate-500" id="val-swap-abs">
                        {{ number_format($m->swap_used_mb) }} / {{ number_format($m->swap_total_mb) }} MB
                    </span>
                </div>
                <span class="text-xl font-semibold text-slate-200" id="val-swap">{{ $swap }}%</span>
                <div class="mt-2 h-1.5 rounded-full bg-slate-800 overflow-hidden">
                    <div class="h-1.5 rounded-full transition-all" id="bar-swap"
                         style="width:{{ min($swap ?? 0,100) }}%; background:{{ $gaugeColor($swap ?? 0) }}"></div>
                </div>
            </div>
            @endif
        </div>

        {{-- Disk --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
            <div class="flex items-center justify-between mb-3">
                <p class="text-xs font-medium text-slate-400">Disk usage</p>
                <span class="text-[11px] text-slate-500" id="val-disk-abs">
                    {{ number_format($m->disk_used_gb, 1) }} / {{ number_format($m->disk_total_gb, 1) }} GB
                </span>
            </div>
            <span class="text-3xl font-bold text-slate-50" id="val-disk">{{ $disk }}%</span>
            <div class="mt-3 h-2 rounded-full bg-slate-800 overflow-hidden">
                <div class="h-2 rounded-full transition-all" id="bar-disk"
                     style="width:{{ min($disk,100) }}%; background:{{ $gaugeColor($disk) }}"></div>
            </div>
        </div>
    </div>

    @if(! empty($diskGrowth))
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-3.5">
            <h2 class="text-sm font-semibold text-slate-200">Disk growth forecast</h2>
            <p class="text-[11px] text-slate-500 mt-0.5">
                Daily mount snapshots with linear growth fit. Alerts when a volume may fill within
                {{ (int) config('stackpilot.metrics.disk_growth.alert_eta_days', 14) }} days.
            </p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="bg-slate-800/40 border-b border-slate-800 text-[10px] uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-4 py-2 text-left">Mount</th>
                        <th class="px-4 py-2 text-right">Used</th>
                        <th class="px-4 py-2 text-right hidden sm:table-cell">Growth / day</th>
                        <th class="px-4 py-2 text-right">Days to full</th>
                        <th class="px-4 py-2 text-left hidden md:table-cell">Trend</th>
                        <th class="px-4 py-2 text-left hidden lg:table-cell">Notes</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/50">
                    @foreach($diskGrowth as $g)
                        @php
                            $eta = $g['days_until_full'] ?? null;
                            $etaClass = $eta === null
                                ? 'text-slate-400'
                                : ($eta <= 7 ? 'text-red-300' : ($eta <= 14 ? 'text-amber-300' : 'text-slate-200'));
                            $trend = $g['trend'] ?? 'insufficient_data';
                        @endphp
                        <tr class="hover:bg-slate-800/20">
                            <td class="px-4 py-2.5 font-mono text-slate-200">
                                {{ $g['mount'] }}
                                @if(! empty($g['fs']))
                                    <span class="block text-[10px] text-slate-600 truncate max-w-[12rem]">{{ $g['fs'] }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-right text-slate-300 tabular-nums">
                                {{ number_format($g['used_gb'] ?? 0, 1) }}
                                <span class="text-slate-600">/</span>
                                {{ number_format($g['size_gb'] ?? 0, 1) }} GB
                                @if(isset($g['use_percent']))
                                    <span class="block text-[10px] text-slate-500">{{ $g['use_percent'] }}%</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-right text-slate-400 tabular-nums hidden sm:table-cell">
                                @if($g['growth_gb_per_day'] !== null)
                                    {{ ($g['growth_gb_per_day'] > 0 ? '+' : '').number_format($g['growth_gb_per_day'], 2) }} GB
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-right font-medium tabular-nums {{ $etaClass }}">
                                @if($eta !== null)
                                    {{ $eta < 1 ? '< 1' : number_format($eta, 1) }}
                                    @if(! empty($g['full_at']))
                                        <span class="block text-[10px] font-normal text-slate-500">~{{ $g['full_at'] }}</span>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-4 py-2.5 hidden md:table-cell">
                                <span class="text-[10px] uppercase tracking-wider
                                    {{ $trend === 'growing' ? 'text-amber-300' : ($trend === 'shrinking' ? 'text-emerald-400' : 'text-slate-500') }}">
                                    {{ $trend === 'insufficient_data' ? 'Collecting' : str_replace('_', ' ', $trend) }}
                                </span>
                                @if(! empty($g['confidence']) && $trend !== 'insufficient_data')
                                    <span class="ml-1 text-[10px] text-slate-600">· {{ $g['confidence'] }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-slate-500 hidden lg:table-cell max-w-xs">
                                {{ $g['message'] ?? '' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @elseif($limits->can('metrics') && $latestMetric)
    <div class="rounded-xl border border-dashed border-slate-800 bg-slate-900/40 px-5 py-4">
        <p class="text-xs font-medium text-slate-300">Disk growth forecast</p>
        <p class="text-[11px] text-slate-500 mt-1">
            After a few days of automatic metrics collection, sshship will show per-mount growth rate and days until full.
            Make sure the scheduler is running so daily snapshots accumulate.
        </p>
    </div>
    @endif

    {{-- Sparkline history --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
        <div class="flex items-center justify-between mb-4">
            <div>
                <p class="text-xs font-medium text-slate-400">Last hour</p>
                <p class="text-[10px] text-slate-600 mt-0.5">
                    <span class="text-emerald-400">— CPU</span>
                    <span class="ml-2 text-sky-400">— RAM</span>
                    <span class="ml-2 text-amber-400">— Disk</span>
                </p>
            </div>
            <button onclick="collectNow()" id="collect-btn"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-2.5 py-1.5 text-[11px] text-slate-400 hover:bg-slate-800 hover:text-slate-200 transition-colors">
                <svg class="h-3 w-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                </svg>
                Refresh now
            </button>
        </div>
        @if ($metrics->count() < 2)
            <p class="text-xs text-slate-500 py-4 text-center">
                Only {{ $metrics->count() }} reading so far — collecting more over time will make the chart smoother.
                Keep the scheduler running: <code class="rounded bg-slate-800 px-1 py-0.5 text-slate-300">php artisan schedule:work</code>
            </p>
        @endif
        <div class="relative h-28 w-full">
            <canvas id="sparkline" class="w-full h-full"></canvas>
        </div>
        <p class="mt-1 text-[10px] text-slate-600 text-right flex items-center justify-between">
            <button onclick="document.getElementById('raw-readings').classList.toggle('hidden')"
                    class="text-slate-600 hover:text-slate-400 text-[10px] underline underline-offset-2">
                show raw data
            </button>
            <span>
                Auto-refreshes every 60s ·
                <span id="reading-count">{{ $metrics->count() }} {{ Str::plural('reading', $metrics->count()) }}</span>
            </span>
        </p>
        {{-- Raw readings debug table --}}
        <div id="raw-readings" class="hidden mt-2 overflow-x-auto rounded-lg border border-slate-800">
            <table class="w-full text-[10px] font-mono">
                <thead>
                    <tr class="border-b border-slate-800 bg-slate-800/50">
                        <th class="px-2 py-1 text-left text-slate-400">Time</th>
                        <th class="px-2 py-1 text-right text-emerald-400">CPU %</th>
                        <th class="px-2 py-1 text-right text-slate-400">IOwait</th>
                        <th class="px-2 py-1 text-right text-slate-400">Steal</th>
                        <th class="px-2 py-1 text-right text-sky-400">RAM %</th>
                        <th class="px-2 py-1 text-right text-violet-400">Swap %</th>
                        <th class="px-2 py-1 text-right text-amber-400">Disk %</th>
                        <th class="px-2 py-1 text-right text-slate-400">RAM MB</th>
                        <th class="px-2 py-1 text-right text-slate-400">Disk GB</th>
                        <th class="px-2 py-1 text-right text-slate-400">Load</th>
                        <th class="px-2 py-1 text-right text-slate-400">Net KB/s</th>
                        <th class="px-2 py-1 text-right text-slate-400">Disk KB/s</th>
                    </tr>
                </thead>
                <tbody id="raw-readings-body">
                    @foreach ($metrics as $m)
                    <tr class="border-b border-slate-800/50 hover:bg-slate-800/30">
                        <td class="px-2 py-1 text-slate-500">{{ $m->recorded_at->format('H:i:s') }}</td>
                        <td class="px-2 py-1 text-right {{ $m->cpu_percent >= 85 ? 'text-red-400' : 'text-emerald-400' }}">{{ round($m->cpu_percent, 1) }}</td>
                        <td class="px-2 py-1 text-right text-slate-400">{{ $m->cpu_iowait_percent !== null ? round($m->cpu_iowait_percent, 1) : '—' }}</td>
                        <td class="px-2 py-1 text-right text-slate-400">{{ $m->cpu_steal_percent !== null ? round($m->cpu_steal_percent, 1) : '—' }}</td>
                        <td class="px-2 py-1 text-right {{ $m->ramPercent() >= 85 ? 'text-red-400' : 'text-sky-400' }}">{{ round($m->ramPercent(), 1) }}</td>
                        <td class="px-2 py-1 text-right text-slate-400">{{ $m->swapPercent() !== null ? round($m->swapPercent(), 1) : '—' }}</td>
                        <td class="px-2 py-1 text-right {{ $m->diskPercent() >= 85 ? 'text-red-400' : 'text-amber-400' }}">{{ round($m->diskPercent(), 1) }}</td>
                        <td class="px-2 py-1 text-right text-slate-400">{{ round($m->ram_used_mb) }} / {{ round($m->ram_total_mb) }}</td>
                        <td class="px-2 py-1 text-right text-slate-400">{{ round($m->disk_used_gb, 1) }} / {{ round($m->disk_total_gb, 1) }}</td>
                        <td class="px-2 py-1 text-right text-slate-400">{{ $m->load_avg }}</td>
                        <td class="px-2 py-1 text-right text-slate-400">
                            @if($m->net_rx_kbps !== null || $m->net_tx_kbps !== null)
                                {{ round((float) ($m->net_rx_kbps ?? 0), 1) }}↓ / {{ round((float) ($m->net_tx_kbps ?? 0), 1) }}↑
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-2 py-1 text-right text-slate-400">
                            @if($m->disk_read_kbps !== null || $m->disk_write_kbps !== null)
                                {{ round((float) ($m->disk_read_kbps ?? 0), 1) }}R / {{ round((float) ($m->disk_write_kbps ?? 0), 1) }}W
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    {{-- I/O history --}}
    @if ($latestMetric)
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
        <div class="flex items-center justify-between mb-4">
            <div>
                <p class="text-xs font-medium text-slate-400">I/O (last hour)</p>
                <p class="text-[10px] text-slate-600 mt-0.5">
                    <span class="text-fuchsia-400">— Net RX/TX</span>
                    <span class="ml-2 text-cyan-400">— Disk R/W</span>
                    <span class="ml-2 text-slate-500">IOwait {{ $latestMetric->cpu_iowait_percent !== null ? round($latestMetric->cpu_iowait_percent,1) : '—' }}%</span>
                    <span class="ml-2 text-slate-500">Steal {{ $latestMetric->cpu_steal_percent !== null ? round($latestMetric->cpu_steal_percent,1) : '—' }}%</span>
                </p>
            </div>
        </div>
        <div class="relative h-28 w-full">
            <canvas id="iochart" class="w-full h-full"></canvas>
        </div>
        <p class="mt-1 text-[10px] text-slate-600 text-right">Auto-refreshes every 60s</p>
    </div>
    @endif

    @if($limits->can('db_backups'))
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-sm font-semibold text-slate-200">Database backups</h2>
            <p class="text-[11px] text-slate-500 mt-0.5">Back up databases on this VPS even before the app is imported or deployed in sshship.</p>
        </div>
        <a href="{{ route('servers.backups.index', $server) }}"
           class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-medium text-slate-200 hover:bg-slate-700 transition-colors">
            Manage backups
            <span class="rounded-full bg-slate-950 px-1.5 py-0.5 text-[10px] text-slate-400">{{ $server->databaseBackups()->whereNull('project_id')->count() }}</span>
        </a>
    </div>
    @endif

    @if($limits->can('github_runners') && \App\Support\Features::visible('github_runners'))
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-sm font-semibold text-slate-200">GitHub Actions runner</h2>
            <p class="text-[11px] text-slate-500 mt-0.5">Run CI on this server as a self-hosted runner — primary or backup when hosted minutes run out.</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('runners.create', ['server_id' => $server->id]) }}"
               class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-medium text-slate-200 hover:bg-slate-700 transition-colors">
                Install runner
            </a>
            <a href="{{ route('runners.index') }}"
               class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-medium text-slate-200 hover:bg-slate-700 transition-colors">
                Manage
                <span class="rounded-full bg-slate-950 px-1.5 py-0.5 text-[10px] text-slate-400">{{ $server->githubRunners()->count() }}</span>
            </a>
        </div>
    </div>
    @endif

    {{-- Projects on this server --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-3.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-semibold text-slate-200">{{ __('Projects on this server') }}</h2>
                <a href="{{ route('domains.index', ['server' => $server->id]) }}" class="text-xs text-emerald-400 hover:text-emerald-300">{{ __('Domains & HTTPS →') }}</a>
            </div>
        </div>
        @if ($server->projects->isEmpty())
            <div class="px-5 py-8 text-center text-sm text-slate-500">
                No projects assigned to this server.
                <a href="{{ route('projects.create') }}" class="text-emerald-400 hover:text-emerald-300 ml-1">Add one →</a>
            </div>
        @else
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-800">
                        <th class="px-5 py-3 text-left">Name</th>
                        <th class="px-5 py-3 text-left">Type</th>
                        <th class="px-5 py-3 text-left">{{ __('Domain / HTTPS') }}</th>
                        <th class="px-5 py-3 text-left">Last deploy</th>
                        <th class="px-5 py-3 text-left">Health</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                    @foreach ($server->projects as $project)
                        @php
                            $lastDeploy = $project->deployments->first();
                            $hc = match($project->health_check_status) {
                                \App\Models\Project::HEALTH_UP   => ['dot' => 'bg-emerald-400', 'text' => 'text-emerald-400', 'label' => 'Up'],
                                \App\Models\Project::HEALTH_DOWN => ['dot' => 'bg-red-400',     'text' => 'text-red-400',     'label' => 'Down'],
                                default                          => ['dot' => 'bg-slate-600',   'text' => 'text-slate-500',   'label' => 'Unknown'],
                            };
                        @endphp
                        <tr class="hover:bg-slate-800/20 transition-colors">
                            <td class="px-5 py-3 font-medium text-slate-200">{{ $project->name }}</td>
                            <td class="px-5 py-3 text-xs text-slate-400 uppercase">{{ $project->deployment_type }}</td>
                            @php
                                $https = \App\Support\HttpsState::for($project);
                            @endphp
                            <td class="px-5 py-3 text-xs">
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($https['domain'])<span class="font-mono text-slate-300">{{ $https['domain'] }}</span>@endif
                                    <span class="inline-flex rounded-full border px-2 py-0.5 text-[10px] {{ \App\Support\HttpsState::badgeClass($https['tone']) }}">{{ $https['label'] }}</span>
                                    @if (in_array($https['key'], ['not_set_up', 'failed', 'expired', 'expiring'], true))
                                        <a href="{{ $https['url'] }}" class="text-emerald-400 hover:text-emerald-300">{{ $https['action'] }} →</a>
                                    @endif
                                </div>
                            </td>
                            <td class="px-5 py-3 text-xs text-slate-400">
                                @if ($lastDeploy)
                                    <span class="inline-flex items-center gap-1.5">
                                        @php
                                            $sc = match($lastDeploy->status) {
                                                'success' => 'text-emerald-400', 'failed' => 'text-red-400',
                                                'running' => 'text-sky-400', default => 'text-slate-500'
                                            };
                                        @endphp
                                        <span class="font-medium {{ $sc }}">{{ $lastDeploy->status }}</span>
                                        <span class="text-slate-500">{{ $lastDeploy->created_at->diffForHumans() }}</span>
                                    </span>
                                @else
                                    <span class="text-slate-600">Never</span>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                <span class="inline-flex items-center gap-1.5 text-xs {{ $hc['text'] }}">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $hc['dot'] }}"></span>
                                    {{ $hc['label'] }}
                                </span>
                            </td>
                            <td class="px-5 py-3 text-right">
                                <a href="{{ route('projects.show', $project) }}"
                                   class="text-xs text-slate-400 hover:text-slate-100 transition-colors">View →</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    {{-- Monitoring setup: Observatory when configured; Blade wizard otherwise --}}
    @if($limits->can('metrics') || $limits->can('alerts') || $limits->can('docker_monitoring'))
        @if($obsConfigured)
        <div id="monitoring-setup" class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <div class="px-5 py-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-slate-200">Monitoring setup</h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Scan, pick watches, and apply suggestions in Observatory.</p>
                </div>
                <a href="{{ route('observatory.handoff', ['next' => $obsServerBase.'#setup']) }}" class="btn-primary-sm">
                    Manage in Observatory →
                </a>
            </div>
        </div>
        @else
    <div id="monitoring-setup" class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-3.5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Monitoring setup</h2>
                <p class="text-[11px] text-slate-500 mt-0.5">Scan, pick watches, apply. Account defaults live under Monitoring.</p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" id="monitoring-setup-scan" onclick="monitoringSetupScan()"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-2.5 py-1.5 text-[11px] text-slate-300 hover:border-slate-500 hover:text-slate-100 transition-colors">
                    Scan
                </button>
                <button type="button" id="monitoring-setup-apply" onclick="monitoringSetupApply()" disabled
                        class="btn-primary-sm opacity-50 pointer-events-none">
                    Apply
                </button>
            </div>
        </div>
        <div class="px-5 py-4 space-y-3">
            <p id="monitoring-setup-status" class="text-xs text-slate-500">Scan to list what’s running.</p>
            <p class="text-[11px] text-slate-500">
                Alerts → {{ auth()->user()?->alertEmail() ?? auth()->user()?->email }}
                · <a href="{{ route('monitoring.index') }}" class="text-slate-300 hover:text-slate-100">All servers</a>
            </p>
            <div id="monitoring-setup-discovered" class="hidden flex flex-wrap gap-2 text-[11px]"></div>
            <div id="monitoring-setup-list" class="space-y-2"></div>
        </div>
    </div>
        @endif
    @endif

    {{-- Docker / PM2 / log-pattern alerts: Pro+. Starter = ship + basic health; show teaser below. --}}
    @if($limits->can('docker_monitoring'))
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-3.5 flex items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Docker</h2>
                <p class="text-[11px] text-slate-500 mt-0.5">Containers + quick logs (collected live via executor).</p>
            </div>
            <button type="button" onclick="dockerRefresh()"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-2.5 py-1.5 text-[11px] text-slate-400 hover:bg-slate-800 hover:text-slate-200 transition-colors">
                Refresh
            </button>
        </div>

        <div class="px-5 py-4 space-y-3">
            <div id="docker-msg" class="hidden text-xs"></div>

            <div class="flex flex-wrap items-end gap-3">
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Container</label>
                    <select id="docker-container" class="min-w-64 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                        <option value="">Click Refresh</option>
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Lines</label>
                    <input id="docker-lines" type="number" min="10" max="5000" value="200"
                           class="w-24 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Since (min)</label>
                    <input id="docker-since" type="number" min="1" max="1440" value="60"
                           class="w-24 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Filter</label>
                    <input id="docker-filter" placeholder="optional"
                           class="w-56 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <button type="button" onclick="dockerLoadLogs()"
                        class="btn-primary">
                    View logs
                </button>
                <button type="button" onclick="dockerToggleStream()"
                        class="rounded-lg border border-slate-700 bg-slate-800 px-4 py-2 text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                    Live stream
                </button>
                <a id="docker-download" href="#"
                   class="rounded-lg border border-slate-700 bg-slate-800 px-4 py-2 text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                    Download
                </a>
            </div>

            <div class="overflow-x-auto rounded-lg border border-slate-800">
                <table class="w-full text-xs">
                    <thead class="bg-slate-800/40 border-b border-slate-800 text-[10px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-3 py-2 text-left">Name</th>
                            <th class="px-3 py-2 text-left hidden md:table-cell">Image</th>
                            <th class="px-3 py-2 text-left">State</th>
                            <th class="px-3 py-2 text-left hidden lg:table-cell">Status</th>
                            @if($canOperateServer ?? false)
                            <th class="px-3 py-2 text-right">Actions</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody id="docker-table" class="divide-y divide-slate-800/50">
                        <tr><td class="px-3 py-3 text-slate-500" colspan="{{ ($canOperateServer ?? false) ? 5 : 4 }}">Click Refresh to load containers over SSH.</td></tr>
                    </tbody>
                </table>
            </div>

            <div class="rounded-lg border border-slate-800 bg-slate-950/40 px-4 py-3">
                <p class="text-[10px] uppercase tracking-wider text-slate-500 mb-2">Quick stats</p>
                <div id="docker-stats" class="text-xs text-slate-500">Click Refresh to load stats.</div>
            </div>

            <pre id="docker-logs" class="hidden max-h-80 overflow-auto rounded-lg border border-slate-800 bg-slate-950 p-3 text-xs font-mono text-slate-300 whitespace-pre-wrap break-words"></pre>
        </div>
    </div>

    @include('servers.partials.pm2-panel', ['server' => $server])

    {{-- systemd / journal (via executor / SSH) --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-3.5 flex items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">systemd</h2>
                <p class="text-[11px] text-slate-500 mt-0.5">Service status + journal logs (live via executor).</p>
            </div>
            <button type="button" onclick="systemdRefresh()"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-2.5 py-1.5 text-[11px] text-slate-400 hover:bg-slate-800 hover:text-slate-200 transition-colors">
                Refresh
            </button>
        </div>

        <div class="px-5 py-4 space-y-3">
            <div id="systemd-msg" class="hidden text-xs"></div>

            <div class="flex flex-wrap items-end gap-3">
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Unit</label>
                    <select id="systemd-unit" class="min-w-64 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                        <option value="">Click Refresh</option>
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Lines</label>
                    <input id="systemd-lines" type="number" min="10" max="2000" value="200"
                           class="w-24 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Since (min)</label>
                    <input id="systemd-since" type="number" min="1" max="10080" value="240"
                           class="w-24 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Filter</label>
                    <input id="systemd-filter" placeholder="optional"
                           class="w-56 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <button type="button" onclick="systemdLoadJournal()"
                        class="btn-primary">
                    View journal
                </button>
                <button type="button" onclick="systemdToggleStream()"
                        class="rounded-lg border border-slate-700 bg-slate-800 px-4 py-2 text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                    Live stream
                </button>
                <a id="systemd-download" href="#"
                   class="rounded-lg border border-slate-700 bg-slate-800 px-4 py-2 text-sm font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                    Download
                </a>
            </div>

            <div class="overflow-x-auto rounded-lg border border-slate-800">
                <table class="w-full text-xs">
                    <thead class="bg-slate-800/40 border-b border-slate-800 text-[10px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-3 py-2 text-left">Unit</th>
                            <th class="px-3 py-2 text-left hidden md:table-cell">Load</th>
                            <th class="px-3 py-2 text-left">Active</th>
                            <th class="px-3 py-2 text-left hidden lg:table-cell">Sub</th>
                            <th class="px-3 py-2 text-left hidden lg:table-cell">Description</th>
                            @if($canManageServer ?? true)
                            <th class="px-3 py-2 text-right">Watch</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody id="systemd-table" class="divide-y divide-slate-800/50">
                        <tr><td class="px-3 py-3 text-slate-500" colspan="{{ ($canManageServer ?? true) ? 6 : 5 }}">Click Refresh to load services over SSH.</td></tr>
                    </tbody>
                </table>
            </div>

            @if($canManageServer ?? true)
            <div class="rounded-lg border border-slate-800 bg-slate-950/40 p-4 space-y-3">
                <div>
                    <h3 class="text-xs font-semibold text-slate-200">Watch for alerts</h3>
                    <p class="text-[11px] text-slate-500 mt-0.5">Get a critical alert when a watched unit is not active (nginx, mysql, mongod, …).</p>
                </div>

                @if($obsConfigured)
                    @php $watches = $server->systemdWatches ?? collect(); @endphp
                    @if($watches->isNotEmpty())
                    <ul class="divide-y divide-slate-800/60 rounded-lg border border-slate-800 overflow-hidden">
                        @foreach($watches as $watch)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 bg-slate-900/40">
                            <div class="min-w-0">
                                <span class="font-mono text-xs text-slate-200">{{ $watch->unit }}</span>
                                @if($watch->is_down)
                                    <span class="ml-2 text-[10px] uppercase tracking-wider text-red-300">down ({{ $watch->last_state ?? 'inactive' }})</span>
                                @elseif(! $watch->enabled)
                                    <span class="ml-2 text-[10px] uppercase tracking-wider text-slate-500">paused</span>
                                @else
                                    <span class="ml-2 text-[10px] uppercase tracking-wider text-emerald-400/80">watching</span>
                                @endif
                            </div>
                        </li>
                        @endforeach
                    </ul>
                    @endif
                    <a href="{{ route('observatory.handoff', ['next' => $obsServerBase.'#watches']) }}" class="btn-primary-sm inline-flex">
                        Manage watches in Observatory →
                    </a>
                @else
                @php $watches = $server->systemdWatches ?? collect(); @endphp
                @if($watches->isNotEmpty())
                <ul class="divide-y divide-slate-800/60 rounded-lg border border-slate-800 overflow-hidden">
                    @foreach($watches as $watch)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 bg-slate-900/40">
                        <div class="min-w-0">
                            <span class="font-mono text-xs text-slate-200">{{ $watch->unit }}</span>
                            @if($watch->is_down)
                                <span class="ml-2 text-[10px] uppercase tracking-wider text-red-300">down ({{ $watch->last_state ?? 'inactive' }})</span>
                            @elseif(! $watch->enabled)
                                <span class="ml-2 text-[10px] uppercase tracking-wider text-slate-500">paused</span>
                            @else
                                <span class="ml-2 text-[10px] uppercase tracking-wider text-emerald-400/80">watching</span>
                            @endif
                        </div>
                        <div class="flex items-center gap-2">
                            <form method="POST" action="{{ route('servers.systemd.watches.toggle', [$server, $watch]) }}">
                                @csrf
                                @method('PUT')
                                <button type="submit" class="rounded border border-slate-700 px-2 py-1 text-[11px] text-slate-300 hover:bg-slate-800">
                                    {{ $watch->enabled ? 'Pause' : 'Enable' }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('servers.systemd.watches.destroy', [$server, $watch]) }}"
                                  onsubmit="return confirm('Stop watching {{ $watch->unit }}?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded border border-slate-700 px-2 py-1 text-[11px] text-red-300 hover:bg-slate-800">
                                    Remove
                                </button>
                            </form>
                        </div>
                    </li>
                    @endforeach
                </ul>
                @else
                <p class="text-[11px] text-slate-500">No watched units yet. Add one below or use Watch next to a listed service.</p>
                @endif

                <form method="POST" action="{{ route('servers.systemd.watches.store', $server) }}" class="flex flex-wrap items-end gap-2" id="systemd-watch-form">
                    @csrf
                    <div class="space-y-1 flex-1 min-w-48">
                        <label for="systemd-watch-unit" class="text-[10px] text-slate-400 uppercase tracking-wider">Unit name</label>
                        <input id="systemd-watch-unit" name="unit" type="text" required maxlength="180"
                               placeholder="nginx or mysql.service"
                               list="systemd-watch-suggestions"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500 font-mono"
                               value="{{ old('unit') }}">
                        <datalist id="systemd-watch-suggestions"></datalist>
                    </div>
                    <button type="submit" class="btn-primary">
                        Watch unit
                    </button>
                </form>
                @error('unit')
                    <p class="text-xs text-red-300">{{ $message }}</p>
                @enderror
                @endif
            </div>
            @endif

            <pre id="systemd-journal" class="hidden max-h-80 overflow-auto rounded-lg border border-slate-800 bg-slate-950 p-3 text-xs font-mono text-slate-300 whitespace-pre-wrap break-words"></pre>
        </div>
    </div>

    {{-- Log pattern alerts (Docker logs / systemd journal) --}}
    @if($obsConfigured)
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="px-5 py-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Log alerts</h2>
                <p class="text-[11px] text-slate-500 mt-0.5">Pattern alerts for Docker, PM2, and systemd journal.</p>
            </div>
            <a href="{{ route('observatory.handoff', ['next' => $obsServerBase.'#log-alerts']) }}" class="btn-primary-sm">
                Manage in Observatory →
            </a>
        </div>
    </div>
    @else
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-3.5 flex items-center justify-between">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Log alerts</h2>
                <p class="text-[11px] text-slate-500 mt-0.5">Alert on patterns in Docker or PM2 logs (systemd journal also supported).</p>
            </div>
            @if($canManageServer ?? true)
            <button onclick="document.getElementById('new-log-alert-form').classList.toggle('hidden')"
                    class="btn-primary-sm">
                + Add rule
            </button>
            @endif
        </div>

        @if($canManageServer ?? true)
        <div id="new-log-alert-form" class="hidden border-b border-slate-800 px-5 py-4 bg-slate-950/30">
            <form method="POST" action="{{ route('log-alerts.store', $server) }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Source</label>
                    <select name="source" id="log-alert-source" onchange="logAlertSourceChanged()"
                            class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                        <option value="docker">Docker</option>
                        <option value="pm2">PM2</option>
                        <option value="systemd">systemd</option>
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Target</label>
                    <select id="log-alert-target-select" onchange="logAlertTargetPicked()"
                            class="min-w-56 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                        <option value="">— type or pick after scan —</option>
                    </select>
                    <input name="target" id="log-alert-target" placeholder="container / PM2 name (or unit)" required
                           class="mt-1 w-64 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Pattern</label>
                    <input name="pattern" placeholder="e.g. error, panic, OOM" required
                           class="w-64 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Window (min)</label>
                    <input name="window_minutes" type="number" min="1" max="60" value="5"
                           class="w-20 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Threshold</label>
                    <input name="threshold_count" type="number" min="1" max="5000" value="1"
                           class="w-24 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Cooldown (min)</label>
                    <input name="cooldown_minutes" type="number" min="5" max="1440" value="30"
                           class="w-20 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Notify via</label>
                    <div class="flex items-center gap-3 py-2">
                        <label class="flex items-center gap-1.5 text-xs text-slate-300 cursor-pointer">
                            <input type="hidden" name="notify_email" value="0">
                            <input type="checkbox" name="notify_email" value="1" checked class="h-3.5 w-3.5 rounded border-slate-600 bg-slate-800 text-emerald-500"> Email
                        </label>
                        <label class="flex items-center gap-1.5 text-xs text-slate-300 cursor-pointer">
                            <input type="checkbox" name="notify_slack" value="1" class="h-3.5 w-3.5 rounded border-slate-600 bg-slate-800 text-emerald-500"> Slack
                        </label>
                        <label class="flex items-center gap-1.5 text-xs text-slate-300 cursor-pointer">
                            <input type="checkbox" name="notify_discord" value="1" class="h-3.5 w-3.5 rounded border-slate-600 bg-slate-800 text-emerald-500"> Discord
                        </label>
                    </div>
                </div>
                <button type="submit" class="btn-primary">
                    Save
                </button>
            </form>
        </div>
        @endif

        @php $logRules = $server->logAlertRules ?? collect(); @endphp
        @if ($logRules->isEmpty())
            <div class="px-5 py-8 text-center text-sm text-slate-500">No log alert rules yet.</div>
        @else
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-800 bg-slate-800/40">
                        <th class="px-5 py-3 text-left">Rule</th>
                        <th class="px-5 py-3 text-left hidden md:table-cell">Notify</th>
                        <th class="px-5 py-3 text-left hidden lg:table-cell">Cooldown</th>
                        <th class="px-5 py-3 text-left hidden lg:table-cell">Last alert</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/40">
                    @foreach ($logRules as $rule)
                    <tr class="hover:bg-slate-800/20">
                        <td class="px-5 py-3">
                            <span class="inline-flex items-center gap-2">
                                <span class="h-2 w-2 rounded-full {{ $rule->enabled ? 'bg-emerald-400' : 'bg-slate-600' }}"></span>
                                <code class="text-sm font-medium text-slate-200">
                                    {{ strtoupper($rule->source) }} {{ $rule->target }} :: "{{ $rule->pattern }}" ({{ $rule->threshold_count }}/{{ $rule->window_minutes }}m)
                                </code>
                            </span>
                        </td>
                        <td class="px-5 py-3 hidden md:table-cell text-xs text-slate-400">
                            {{ collect(['email' => $rule->notify_email, 'slack' => $rule->notify_slack, 'discord' => $rule->notify_discord])->filter()->keys()->join(', ') ?: '—' }}
                        </td>
                        <td class="px-5 py-3 hidden lg:table-cell text-xs text-slate-500">{{ $rule->cooldown_minutes }}m</td>
                        <td class="px-5 py-3 hidden lg:table-cell text-xs text-slate-500">{{ $rule->last_alerted_at?->diffForHumans() ?? '—' }}</td>
                        <td class="px-5 py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <form method="POST" action="{{ route('log-alerts.toggle', [$server, $rule]) }}" class="inline">
                                    @csrf @method('PUT')
                                    <button type="submit" class="rounded border border-slate-700 bg-slate-800 px-2 py-1 text-[10px] text-slate-400 hover:text-slate-200 transition-colors">
                                        {{ $rule->enabled ? 'Pause' : 'Enable' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('log-alerts.destroy', [$server, $rule]) }}"
                                      onsubmit="return confirm('Delete this log alert rule?')" class="inline">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="rounded border border-slate-700 bg-slate-800 p-1.5 text-slate-400 hover:text-red-400 transition-colors">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    @endif {{-- obsConfigured log alerts --}}
    @elseif($limits->can('ssh_terminal'))
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden p-5">
            @include('partials.plan-gate', [
                'feature' => 'docker_monitoring',
                'label' => 'Docker & PM2 monitoring',
                'description' => 'Starter is for shipping code and basic health (metrics, threshold alerts, web terminal). Upgrade to Pro for Docker/PM2 views, log streaming, and log-pattern alerts.',
            ])
        </div>
    @endif

    {{-- Alert rules — starter+ --}}
    @if($limits->cannot('alerts'))
        @include('partials.plan-gate', [
            'feature'     => 'alerts',
            'label'       => 'Monitoring Alerts',
            'description' => 'Get notified via email, Slack, or Discord when CPU, RAM, or disk crosses a threshold.',
        ])
    @elseif($obsConfigured)
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="px-5 py-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Monitoring alerts</h2>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Threshold and rate-of-change rules — manage in Observatory.
                    Emails go to
                    <span class="text-slate-400">{{ auth()->user()?->alertEmail() ?? auth()->user()?->email }}</span>
                    (<a href="{{ route('profile.show') }}" class="text-emerald-400 hover:text-emerald-300">change</a>).
                </p>
            </div>
            <a href="{{ route('observatory.handoff', ['next' => $obsServerBase.'#rules']) }}" class="btn-primary-sm">
                Manage in Observatory →
            </a>
        </div>
    </div>
    @else
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-3.5 flex items-center justify-between">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Monitoring alerts</h2>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Critical defaults: CPU/RAM/disk &gt; 90%. Emails go to
                    <span class="text-slate-400">{{ auth()->user()?->alertEmail() ?? auth()->user()?->email }}</span>
                    (<a href="{{ route('profile.show') }}" class="text-emerald-400 hover:text-emerald-300">change</a>).
                </p>
            </div>
            <button onclick="document.getElementById('new-alert-form').classList.toggle('hidden')"
                    class="btn-primary-sm">
                + Add rule
            </button>
        </div>

        {{-- Add rule form --}}
        <div id="new-alert-form" class="hidden border-b border-slate-800 px-5 py-4 bg-slate-950/30">
            <form method="POST" action="{{ route('alerts.store', $server) }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Type</label>
                    <select name="kind" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                        <option value="threshold">Threshold</option>
                        <option value="rate_of_change">Rate of change</option>
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Metric</label>
                    <select name="metric" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                        <option value="cpu">CPU</option>
                        <option value="ram">RAM</option>
                        <option value="disk">Disk</option>
                        <option value="cpu_iowait">CPU IOwait</option>
                        <option value="cpu_steal">CPU Steal</option>
                        <option value="net_rx">Net RX (KB/s)</option>
                        <option value="net_tx">Net TX (KB/s)</option>
                        <option value="disk_read">Disk Read (KB/s)</option>
                        <option value="disk_write">Disk Write (KB/s)</option>
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Condition</label>
                    <select name="operator" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                        <option value="gt">above (&gt;)</option>
                        <option value="lt">below (&lt;)</option>
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Threshold %</label>
                    <input name="threshold" type="number" min="1" max="99" value="80" class="w-20 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Threshold value</label>
                    <input name="threshold_value" type="number" min="0" step="0.1" value="" placeholder="(optional)"
                           class="w-28 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Window (min)</label>
                    <input name="window_minutes" type="number" min="1" max="120" value="5" class="w-20 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Breaches</label>
                    <input name="breach_count" type="number" min="1" max="120" value="3" class="w-20 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">ROC mins</label>
                    <input name="roc_minutes" type="number" min="2" max="240" value="" placeholder="(optional)" class="w-24 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">ROC threshold</label>
                    <input name="roc_threshold" type="number" min="0" max="99" step="0.1" value="" placeholder="(optional)" class="w-28 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Cooldown (min)</label>
                    <input name="cooldown_minutes" type="number" min="5" max="1440" value="60" class="w-20 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Recovery</label>
                    <div class="flex items-center gap-2 py-2">
                        <label class="flex items-center gap-1.5 text-xs text-slate-300 cursor-pointer">
                            <input type="hidden" name="notify_recovery" value="0">
                            <input type="checkbox" name="notify_recovery" value="1" checked class="h-3.5 w-3.5 rounded border-slate-600 bg-slate-800 text-emerald-500"> Notify on recovery
                        </label>
                    </div>
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-400 uppercase tracking-wider">Notify via</label>
                    <div class="flex items-center gap-3 py-2">
                        <label class="flex items-center gap-1.5 text-xs text-slate-300 cursor-pointer">
                            <input type="hidden" name="notify_email" value="0">
                            <input type="checkbox" name="notify_email" value="1" checked class="h-3.5 w-3.5 rounded border-slate-600 bg-slate-800 text-emerald-500"> Email
                        </label>
                        <label class="flex items-center gap-1.5 text-xs text-slate-300 cursor-pointer">
                            <input type="checkbox" name="notify_slack" value="1" class="h-3.5 w-3.5 rounded border-slate-600 bg-slate-800 text-emerald-500"> Slack
                        </label>
                        <label class="flex items-center gap-1.5 text-xs text-slate-300 cursor-pointer">
                            <input type="checkbox" name="notify_discord" value="1" class="h-3.5 w-3.5 rounded border-slate-600 bg-slate-800 text-emerald-500"> Discord
                        </label>
                    </div>
                </div>
                <button type="submit" class="btn-primary">
                    Save
                </button>
            </form>
        </div>

        {{-- Existing rules --}}
        @php $rules = $server->alertRules; @endphp
        @if ($rules->isEmpty())
            <div class="px-5 py-8 text-center text-sm text-slate-500">No alert rules yet.</div>
        @else
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-800 bg-slate-800/40">
                        <th class="px-5 py-3 text-left">Rule</th>
                        <th class="px-5 py-3 text-left hidden md:table-cell">Notify</th>
                        <th class="px-5 py-3 text-left hidden lg:table-cell">Cooldown</th>
                        <th class="px-5 py-3 text-left hidden lg:table-cell">Last alert</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/40">
                    @foreach ($rules as $rule)
                    <tr class="hover:bg-slate-800/20">
                        <td class="px-5 py-3">
                            <span class="inline-flex items-center gap-2">
                                <span class="h-2 w-2 rounded-full {{ $rule->enabled ? 'bg-emerald-400' : 'bg-slate-600' }}"></span>
                                <code class="text-sm font-medium text-slate-200">{{ $rule->label() }}</code>
                            </span>
                        </td>
                        <td class="px-5 py-3 hidden md:table-cell text-xs text-slate-400">
                            {{ collect(['email' => $rule->notify_email, 'slack' => $rule->notify_slack, 'discord' => $rule->notify_discord])->filter()->keys()->join(', ') ?: '—' }}
                        </td>
                        <td class="px-5 py-3 hidden lg:table-cell text-xs text-slate-500">{{ $rule->cooldown_minutes }}m</td>
                        <td class="px-5 py-3 hidden lg:table-cell text-xs text-slate-500">{{ $rule->last_alerted_at?->diffForHumans() ?? '—' }}</td>
                        <td class="px-5 py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <form method="POST" action="{{ route('alerts.toggle', [$server, $rule]) }}" class="inline">
                                    @csrf @method('PUT')
                                    <button type="submit" class="rounded border border-slate-700 bg-slate-800 px-2 py-1 text-[10px] text-slate-400 hover:text-slate-200 transition-colors">
                                        {{ $rule->enabled ? 'Pause' : 'Enable' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('alerts.destroy', [$server, $rule]) }}"
                                      onsubmit="return confirm('Delete this alert rule?')" class="inline">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="rounded border border-slate-700 bg-slate-800 p-1.5 text-slate-400 hover:text-red-400 transition-colors">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    @endif {{-- plan:alerts --}}

    @if(($canManageServer ?? true) && $limits->can('ssh_terminal'))
    <details class="rounded-xl border border-slate-800/60 bg-slate-950/20">
        <summary class="cursor-pointer select-none px-5 py-3 text-xs text-slate-500 hover:text-slate-400 transition-colors">
            Advanced server maintenance
        </summary>
        <div class="border-t border-slate-800/60 px-5 py-4 space-y-3">
            <p class="text-[11px] text-slate-500 leading-relaxed max-w-2xl">
                Reboot the VPS, prune Docker, or run other maintenance commands. These actions can interrupt running apps — only use when you know what you are doing.
            </p>
            <a href="{{ route('servers.reset', $server) }}"
               class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-400 hover:border-amber-500/30 hover:bg-amber-500/5 hover:text-amber-200 transition-colors">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                Open reset &amp; maintenance
            </a>
        </div>
    </details>
    @endif

</div>

{{-- Timeline --}}
@if(isset($timeline) && $timeline->isNotEmpty())
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-3.5 flex items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Timeline</h2>
                <p class="text-[11px] text-slate-500 mt-0.5">Deploys, alerts, uptime incidents, and metric spikes in one place.</p>
            </div>
            <a href="{{ route('audit.index') }}" class="text-[11px] text-slate-400 hover:text-slate-200 underline underline-offset-2">View full audit log</a>
        </div>
        <div class="divide-y divide-slate-800/40">
            @foreach($timeline as $e)
                @php
                    $dot = match($e['type']) {
                        'deploy' => 'bg-sky-400',
                        'alert' => 'bg-amber-400',
                        'uptime' => 'bg-red-400',
                        'metrics' => 'bg-emerald-400',
                        default => 'bg-slate-500',
                    };
                @endphp
                <div class="px-5 py-3 flex items-start gap-3">
                    <div class="mt-1.5 h-2 w-2 rounded-full {{ $dot }} shrink-0"></div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            @if(!empty($e['href']))
                                <a href="{{ $e['href'] }}" class="text-sm font-medium text-slate-200 hover:text-white truncate">
                                    {{ $e['title'] }}
                                </a>
                            @else
                                <p class="text-sm font-medium text-slate-200 truncate">{{ $e['title'] }}</p>
                            @endif
                            <span class="text-[11px] text-slate-500">{{ $e['ts']->diffForHumans() }}</span>
                            <span class="text-[10px] uppercase tracking-wider text-slate-600">{{ $e['type'] }}</span>
                        </div>

                        @if(!empty($e['meta']))
                            <div class="mt-1 text-[11px] text-slate-500">
                                @if(($e['type'] ?? null) === 'alert')
                                    <span class="font-mono">
                                        {{ $e['meta']['metric'] ?? 'metric' }}
                                        {{ $e['meta']['operator'] ?? '' }}
                                        {{ $e['meta']['threshold'] ?? '' }}%
                                    </span>
                                    <span class="ml-2">value {{ $e['meta']['value'] ?? '—' }}%</span>
                                @elseif(($e['type'] ?? null) === 'uptime')
                                    <span class="font-mono">{{ $e['meta']['check_name'] ?? 'check' }}</span>
                                    @if(!empty($e['meta']['http_status']))
                                        <span class="ml-2">HTTP {{ $e['meta']['http_status'] }}</span>
                                    @endif
                                    @if(!empty($e['meta']['latency_ms']))
                                        <span class="ml-2">{{ $e['meta']['latency_ms'] }}ms</span>
                                    @endif
                                    @if(!empty($e['meta']['error']))
                                        <span class="ml-2 truncate">{{ $e['meta']['error'] }}</span>
                                    @endif
                                @elseif(($e['type'] ?? null) === 'metrics')
                                    <span class="font-mono">CPU {{ $e['meta']['cpu'] ?? '—' }}%</span>
                                    <span class="ml-2 font-mono">RAM {{ $e['meta']['ram'] ?? '—' }}%</span>
                                    <span class="ml-2 font-mono">Disk {{ $e['meta']['disk'] ?? '—' }}%</span>
                                    @if(!empty($e['meta']['load']))
                                        <span class="ml-2">load {{ $e['meta']['load'] }}</span>
                                    @endif
                                @elseif(($e['type'] ?? null) === 'deploy')
                                    @if(!empty($e['meta']['sha']))
                                        <span class="font-mono">sha {{ Str::limit((string) $e['meta']['sha'], 12, '') }}</span>
                                    @endif
                                    @if(!empty($e['meta']['error']))
                                        <span class="ml-2 truncate">{{ $e['meta']['error'] }}</span>
                                    @endif
                                @endif
                            </div>
                        @endif
                    </div>
                    <div class="text-[10px] text-slate-600 shrink-0">{{ $e['ts']->format('M j, H:i') }}</div>
                </div>
            @endforeach
        </div>
    </div>
@endif

<script>
const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
const MONITORING_SUGGESTIONS_URL = @json(route('servers.monitoring.suggestions', $server));
const MONITORING_APPLY_URL = @json(route('servers.monitoring.apply', $server));
let monitoringSuggestions = [];
let monitoringDiscovered = { docker: { items: [] }, pm2: { items: [] }, systemd: { items: [] } };

async function monitoringSetupScan() {
    const status = document.getElementById('monitoring-setup-status');
    const btn = document.getElementById('monitoring-setup-scan');
    if (status) status.textContent = 'Scanning server…';
    if (btn) { btn.disabled = true; btn.textContent = 'Scanning…'; }
    try {
        const res = await fetch(MONITORING_SUGGESTIONS_URL, { headers: { Accept: 'application/json' } });
        const data = await res.json();
        if (!res.ok || !data.ok) throw new Error(data.message || 'Scan failed');
        monitoringSuggestions = Array.isArray(data.suggestions) ? data.suggestions : [];
        monitoringDiscovered = data.discovered || monitoringDiscovered;
        monitoringSetupRender(data);
        logAlertRefreshTargets();
        if (status) {
            const d = data.discovered || {};
            const dockerN = (d.docker?.items || []).length;
            const pm2N = (d.pm2?.items || []).length;
            const systemdN = (d.systemd?.items || []).length;
            const bits = [];
            if (d.docker?.installed) bits.push(dockerN + ' Docker container' + (dockerN === 1 ? '' : 's'));
            if (d.pm2?.installed) bits.push(pm2N + ' PM2 app' + (pm2N === 1 ? '' : 's'));
            if (d.systemd?.installed) bits.push(systemdN + ' systemd service' + (systemdN === 1 ? '' : 's'));
            status.textContent = bits.length
                ? ('Found ' + bits.join(', ') + '. Tick what you want watched, then Apply.')
                : 'Scan done. Tick suggestions below (or add an uptime URL under Uptime).';
        }
    } catch (e) {
        if (status) status.textContent = e.message || 'Scan failed';
    } finally {
        if (btn) { btn.disabled = false; btn.textContent = 'Scan'; }
        monitoringSetupSyncApply();
    }
}

function monitoringSetupRender(data) {
    const disc = document.getElementById('monitoring-setup-discovered');
    const list = document.getElementById('monitoring-setup-list');
    if (!list) return;

    if (disc) {
        disc.innerHTML = '';
        disc.classList.remove('hidden');
        const d = data.discovered || {};
        const bits = [];
        if (d.docker?.installed) bits.push('Docker ' + (d.docker.items || []).length);
        else bits.push('No Docker');
        if (d.pm2?.installed) bits.push('PM2 ' + (d.pm2.items || []).length);
        else bits.push('No PM2');
        if (d.systemd?.installed) bits.push('systemd ' + (d.systemd.items || []).length);
        else bits.push('No systemd');
        if (data.status?.has_metrics) bits.push('Metrics OK');
        if ((data.status?.uptime_checks || 0) > 0) bits.push('Uptime ' + data.status.uptime_checks);
        disc.className = 'text-[11px] text-slate-500';
        disc.textContent = bits.join(' · ');
    }

    list.innerHTML = '';
    const suggestions = Array.isArray(data.suggestions) ? data.suggestions : [];
    if (!suggestions.length) {
        list.innerHTML = '<p class="text-xs text-slate-500">Nothing to suggest. Add a project health URL, or use Pro for Docker/PM2.</p>';
        monitoringSetupSyncApply();
        return;
    }

    for (const s of suggestions) {
        const id = s.id;
        const done = !!s.already_configured;
        const needsUrl = !!s.needs_url;
        const row = document.createElement(done ? 'div' : 'label');
        row.className = 'flex items-start gap-3 border-b border-slate-800/80 py-2.5 last:border-0' + (done ? '' : ' cursor-pointer');
        const checked = !done && !!s.recommended && !needsUrl;

        if (done) {
            row.innerHTML = `
                <span class="mt-0.5 inline-flex h-3.5 w-3.5 shrink-0 items-center justify-center rounded border border-emerald-700/60 bg-emerald-950/40 text-[9px] text-emerald-400" aria-hidden="true">✓</span>
                <span class="min-w-0 flex-1">
                    <span class="flex flex-wrap items-center gap-2">
                        <span class="text-sm text-slate-200">${escapeHtml(s.title || id)}</span>
                        <span class="text-[10px] text-emerald-500/90">already on</span>
                        ${s.group ? '<span class="text-[10px] text-slate-600">' + escapeHtml(s.group) + '</span>' : ''}
                    </span>
                    <span class="block text-[11px] text-slate-500 mt-0.5">${escapeHtml(s.description || '')}</span>
                </span>
            `;
        } else {
            const urlOptions = Array.isArray(s.url_options) ? s.url_options : [];
            const statusPages = Array.isArray(s.status_pages) ? s.status_pages : [];
            let extras = '';
            if (needsUrl) {
                if (urlOptions.length) {
                    extras += `
                        <select class="monitoring-setup-url-pick mt-1.5 w-full rounded border border-slate-700 bg-slate-950 px-2 py-1 text-[11px] text-slate-200"
                                data-id="${escapeHtml(id)}">
                            <option value="">Choose existing URL…</option>
                            ${urlOptions.map((o) =>
                                '<option value="' + escapeHtml(o.value) + '" data-name="' + escapeHtml(o.name || '') + '">' +
                                escapeHtml(o.label || o.value) + '</option>'
                            ).join('')}
                            <option value="__custom__">Custom URL…</option>
                        </select>
                        <input type="url" class="monitoring-setup-url mt-1.5 w-full rounded border border-slate-700 bg-slate-950 px-2 py-1 text-[11px] text-slate-200 placeholder:text-slate-600 hidden"
                               data-id="${escapeHtml(id)}" placeholder="https://example.com/health" autocomplete="off">
                    `;
                } else {
                    extras += `
                        <input type="url" class="monitoring-setup-url mt-1.5 w-full rounded border border-slate-700 bg-slate-950 px-2 py-1 text-[11px] text-slate-200 placeholder:text-slate-600"
                               data-id="${escapeHtml(id)}" placeholder="https://example.com/health" autocomplete="off">
                    `;
                }
            }
            if (statusPages.length) {
                extras += `
                    <select class="monitoring-setup-status-page mt-1.5 w-full rounded border border-slate-700 bg-slate-950 px-2 py-1 text-[11px] text-slate-200"
                            data-id="${escapeHtml(id)}">
                        <option value="">Status page (optional)</option>
                        ${statusPages.map((p) =>
                            '<option value="' + escapeHtml(String(p.id)) + '">' + escapeHtml(p.name || ('Page #' + p.id)) + '</option>'
                        ).join('')}
                    </select>
                `;
            }
            if (needsUrl && s.payload?.href) {
                extras += '<a class="inline-block mt-1 text-[11px] text-slate-500 hover:text-slate-300" href="' + escapeHtml(s.payload.href) + '">or open Uptime</a>';
            }

            row.innerHTML = `
                <input type="checkbox" class="monitoring-setup-check mt-0.5 h-3.5 w-3.5 rounded border-slate-600 bg-slate-900 text-sky-500"
                       data-id="${escapeHtml(id)}" data-needs-url="${needsUrl ? '1' : '0'}" ${checked ? 'checked' : ''}>
                <span class="min-w-0 flex-1">
                    <span class="flex flex-wrap items-center gap-2">
                        <span class="text-sm text-slate-200">${escapeHtml(s.title || id)}</span>
                        ${s.group ? '<span class="text-[10px] text-slate-600">' + escapeHtml(s.group) + '</span>' : ''}
                    </span>
                    <span class="block text-[11px] text-slate-500 mt-0.5">${escapeHtml(s.description || '')}</span>
                    ${extras}
                </span>
            `;
        }
        list.appendChild(row);
    }

    list.querySelectorAll('.monitoring-setup-check').forEach((el) => {
        el.addEventListener('change', monitoringSetupSyncApply);
    });
    list.querySelectorAll('.monitoring-setup-url-pick').forEach((el) => {
        el.addEventListener('change', () => {
            const sid = el.getAttribute('data-id');
            const urlEl = list.querySelector('.monitoring-setup-url[data-id="' + CSS.escape(sid) + '"]');
            const check = list.querySelector('.monitoring-setup-check[data-id="' + CSS.escape(sid) + '"]');
            if (check && !check.checked) check.checked = true;
            if (urlEl) {
                if (el.value === '__custom__') {
                    urlEl.classList.remove('hidden');
                    urlEl.focus();
                } else {
                    urlEl.classList.add('hidden');
                    urlEl.value = el.value || '';
                }
            }
            monitoringSetupSyncApply();
        });
    });
    list.querySelectorAll('.monitoring-setup-url').forEach((el) => {
        el.addEventListener('input', monitoringSetupSyncApply);
        el.addEventListener('focus', () => {
            const sid = el.getAttribute('data-id');
            const check = list.querySelector('.monitoring-setup-check[data-id="' + CSS.escape(sid) + '"]');
            if (check && !check.checked) {
                check.checked = true;
                monitoringSetupSyncApply();
            }
        });
    });
    list.querySelectorAll('.monitoring-setup-status-page').forEach((el) => {
        el.addEventListener('change', () => {
            const sid = el.getAttribute('data-id');
            const check = list.querySelector('.monitoring-setup-check[data-id="' + CSS.escape(sid) + '"]');
            if (check && !check.checked && el.value) {
                check.checked = true;
                monitoringSetupSyncApply();
            }
        });
    });
    monitoringSetupSyncApply();
}

function monitoringSetupSelectedUrl(id) {
    const pick = document.querySelector('.monitoring-setup-url-pick[data-id="' + CSS.escape(id) + '"]');
    if (pick && pick.value && pick.value !== '__custom__') {
        return {
            url: pick.value.trim(),
            name: pick.selectedOptions?.[0]?.getAttribute('data-name') || '',
        };
    }
    const urlEl = document.querySelector('.monitoring-setup-url[data-id="' + CSS.escape(id) + '"]');
    return { url: (urlEl?.value || '').trim(), name: '' };
}

function monitoringSetupSyncApply() {
    const applyBtn = document.getElementById('monitoring-setup-apply');
    if (!applyBtn) return;
    const checks = [...document.querySelectorAll('.monitoring-setup-check:checked')];
    let ok = checks.length > 0;
    for (const el of checks) {
        if (el.getAttribute('data-needs-url') !== '1') continue;
        const id = el.getAttribute('data-id');
        const { url } = monitoringSetupSelectedUrl(id);
        if (!url || !/^https?:\/\//i.test(url)) {
            ok = false;
            break;
        }
    }
    applyBtn.disabled = !ok;
    applyBtn.classList.toggle('opacity-50', !ok);
    applyBtn.classList.toggle('pointer-events-none', !ok);
}

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

async function monitoringSetupApply() {
    const status = document.getElementById('monitoring-setup-status');
    const checks = [...document.querySelectorAll('.monitoring-setup-check:checked')];
    const ids = [];
    const payloads = {};
    for (const el of checks) {
        const id = el.getAttribute('data-id');
        if (!id) continue;
        const payload = {};
        if (el.getAttribute('data-needs-url') === '1') {
            const picked = monitoringSetupSelectedUrl(id);
            if (!picked.url || !/^https?:\/\//i.test(picked.url)) {
                if (status) status.textContent = 'Choose an existing URL or enter a public https URL.';
                return;
            }
            payload.url = picked.url;
            if (picked.name) payload.name = picked.name;
        }
        const pageEl = document.querySelector('.monitoring-setup-status-page[data-id="' + CSS.escape(id) + '"]');
        const pageId = parseInt(pageEl?.value || '', 10);
        if (pageId > 0) payload.status_page_id = pageId;
        if (Object.keys(payload).length) payloads[id] = payload;
        ids.push(id);
    }
    if (!ids.length) {
        if (status) status.textContent = 'Select at least one suggestion first.';
        return;
    }
    if (status) status.textContent = 'Applying…';
    try {
        const res = await fetch(MONITORING_APPLY_URL, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': CSRF,
            },
            body: JSON.stringify({ ids, payloads }),
        });
        const data = await res.json();
        if (!res.ok || !data.ok) throw new Error(data.message || 'Could not apply');
        const applied = (data.applied || []).length;
        const skipped = (data.skipped || []).length;
        if (status) status.textContent = `Applied ${applied}. Skipped ${skipped}. Re-scanning…`;
        await monitoringSetupScan();
        if (applied > 0) {
            setTimeout(() => location.reload(), 800);
        }
    } catch (e) {
        if (status) status.textContent = e.message || 'Apply failed';
    }
}

function logAlertRefreshTargets() {
    const source = document.getElementById('log-alert-source')?.value || 'docker';
    const sel = document.getElementById('log-alert-target-select');
    if (!sel) return;
    const items = source === 'pm2'
        ? (monitoringDiscovered.pm2?.items || [])
        : source === 'docker'
            ? (monitoringDiscovered.docker?.items || [])
            : [];
    sel.innerHTML = '<option value="">— type below or pick —</option>';
    for (const item of items) {
        const name = item.name || '';
        if (!name) continue;
        const opt = document.createElement('option');
        opt.value = name;
        opt.textContent = name + (item.state || item.status ? ' · ' + (item.state || item.status) : '');
        sel.appendChild(opt);
    }
}

function logAlertSourceChanged() {
    logAlertRefreshTargets();
}

function logAlertTargetPicked() {
    const sel = document.getElementById('log-alert-target-select');
    const input = document.getElementById('log-alert-target');
    if (sel && input && sel.value) input.value = sel.value;
}

@if($limits->can('docker_monitoring'))
// ── Docker UI (executor / SSH) ────────────────────────────────────────────────
let dockerContainers = [];
const dockerCanOperate = {{ ($canOperateServer ?? false) ? 'true' : 'false' }};
const DOCKER_ACTION_URL = @json(route('servers.docker.action', $server));

function dockerEscapeHtml(s) {
    return String(s ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function dockerActionLabel(action) {
    return action === 'rm' ? 'Delete' : (action.charAt(0).toUpperCase() + action.slice(1));
}

function dockerActionButtons(name) {
    if (!dockerCanOperate || !name) return '';
    return `<td class="px-3 py-2 text-right whitespace-nowrap">
        <button type="button" onclick="dockerRunAction('restart', ${JSON.stringify(name)})"
                class="rounded border border-slate-700 px-2 py-0.5 text-[10px] text-slate-300 hover:bg-slate-800">Restart</button>
        <button type="button" onclick="dockerRunAction('start', ${JSON.stringify(name)})"
                class="ml-1 rounded border border-slate-700 px-2 py-0.5 text-[10px] text-emerald-300/90 hover:bg-slate-800">Start</button>
        <button type="button" onclick="dockerRunAction('stop', ${JSON.stringify(name)})"
                class="ml-1 rounded border border-slate-700 px-2 py-0.5 text-[10px] text-amber-300/90 hover:bg-slate-800">Stop</button>
        <button type="button" onclick="dockerRunAction('rm', ${JSON.stringify(name)})"
                class="ml-1 rounded border border-red-900/50 px-2 py-0.5 text-[10px] text-red-300/90 hover:bg-red-950/40">Delete</button>
    </td>`;
}

async function dockerRunAction(action, container) {
    if (!dockerCanOperate || !container) return;
    const label = dockerActionLabel(action);
    const promptVerb = action === 'rm' ? 'permanently delete' : action;
    const typed = window.prompt(`Type "${container}" to ${promptVerb} this container:`);
    if (typed === null) return;
    if (typed !== container) {
        dockerSetMsg('Confirmation did not match the container name.', 'error');
        return;
    }
    dockerSetMsg(action === 'rm' ? `Deleting ${container}…` : `${label}ing ${container}…`);
    try {
        const res = await fetch(DOCKER_ACTION_URL, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF,
            },
            body: JSON.stringify({ action, container, confirmation: typed }),
            signal: AbortSignal.timeout(90000),
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            dockerSetMsg(data.message || data.output || `${label} failed.`, 'error');
            return;
        }
        dockerSetMsg(action === 'rm' ? `Deleted ${container}.` : `${label}ed ${container}.`, 'ok');
        dockerRefresh();
    } catch (e) {
        dockerSetMsg(`${label} failed.`, 'error');
    }
}
let dockerStream = null;

function dockerSetMsg(text, kind = 'info') {
    const el = document.getElementById('docker-msg');
    if (!el) return;
    el.classList.remove('hidden');
    el.className = 'text-xs ' + (kind === 'error' ? 'text-red-300' : kind === 'ok' ? 'text-emerald-300' : 'text-slate-400');
    el.textContent = text;
}

function dockerRender() {
    const sel = document.getElementById('docker-container');
    const tbody = document.getElementById('docker-table');
    if (!sel || !tbody) return;
    const colSpan = dockerCanOperate ? 5 : 4;

    sel.innerHTML = '';
    if (!dockerContainers.length) {
        sel.innerHTML = '<option value="">No containers</option>';
    } else {
        dockerContainers.forEach(c => {
            const opt = document.createElement('option');
            opt.value = c.name || c.id || '';
            opt.textContent = (c.name || c.id || 'container') + (c.state ? ` — ${c.state}` : '');
            sel.appendChild(opt);
        });
    }

    tbody.innerHTML = '';
    if (!dockerContainers.length) {
        tbody.innerHTML = `<tr><td class="px-3 py-3 text-slate-500" colspan="${colSpan}">No containers found.</td></tr>`;
        return;
    }

    dockerContainers.forEach(c => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-slate-800/20';
        const name = (c.name || '').replace(/^\//, '');
        tr.innerHTML = `
            <td class="px-3 py-2 text-slate-200 font-mono">${dockerEscapeHtml(name || '—')}</td>
            <td class="px-3 py-2 text-slate-500 hidden md:table-cell">${dockerEscapeHtml(c.image || '—')}</td>
            <td class="px-3 py-2 text-slate-400">${dockerEscapeHtml(c.state || '—')}</td>
            <td class="px-3 py-2 text-slate-500 hidden lg:table-cell">${dockerEscapeHtml(c.status || '—')}</td>
            ${dockerActionButtons(name)}
        `;
        tbody.appendChild(tr);
    });
}

async function dockerRefresh() {
    dockerSetMsg('Loading containers…');
    try {
        const res = await fetch('{{ route('servers.docker.containers', $server) }}', { headers: { 'Accept': 'application/json' }, signal: AbortSignal.timeout(15000) });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            dockerSetMsg(data.message || 'Failed to load containers.', 'error');
            return;
        }
        if (data.docker === false) {
            dockerContainers = [];
            dockerRender();
            dockerSetMsg('Docker is not installed on this server.', 'error');
            return;
        }
        dockerContainers = data.items || [];
        monitoringDiscovered = monitoringDiscovered || { docker: { items: [] }, pm2: { items: [] } };
        monitoringDiscovered.docker = { installed: true, items: dockerContainers };
        if (typeof logAlertRefreshTargets === 'function') logAlertRefreshTargets();
        dockerRender();
        dockerSetMsg(`Loaded ${dockerContainers.length} container(s).`, 'ok');
        dockerRefreshStats();
    } catch (e) {
        dockerSetMsg('Failed to load containers.', 'error');
    }
}

async function dockerRefreshStats() {
    const el = document.getElementById('docker-stats');
    if (!el) return;
    el.textContent = 'Loading…';
    try {
        const res = await fetch('{{ route('servers.docker.stats', $server) }}', { headers: { 'Accept': 'application/json' }, signal: AbortSignal.timeout(15000) });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            el.textContent = data.message || 'Failed to load stats.';
            return;
        }
        if (data.docker === false) {
            el.textContent = 'Docker not installed.';
            return;
        }
        const items = data.items || [];
        if (!items.length) {
            el.textContent = 'No running containers.';
            return;
        }
        el.innerHTML = items.slice(0, 8).map(i =>
            `<div class="flex flex-wrap gap-x-3 gap-y-1">
                <span class="font-mono text-slate-300">${i.name || '—'}</span>
                <span>cpu ${i.cpu || '—'}</span>
                <span>mem ${i.mem || '—'}</span>
                <span class="hidden md:inline">mem ${i.mem_usage || '—'}</span>
                <span class="hidden lg:inline">net ${i.net_io || '—'}</span>
                <span class="hidden lg:inline">blk ${i.block_io || '—'}</span>
            </div>`
        ).join('');
    } catch {
        el.textContent = 'Failed to load stats.';
    }
}

async function dockerLoadLogs() {
    const sel = document.getElementById('docker-container');
    const lines = document.getElementById('docker-lines');
    const since = document.getElementById('docker-since');
    const filter = document.getElementById('docker-filter');
    const dl = document.getElementById('docker-download');
    const out = document.getElementById('docker-logs');
    if (!sel || !lines || !out) return;
    if (!sel.value) {
        dockerSetMsg('Pick a container first.', 'error');
        return;
    }
    out.classList.remove('hidden');
    out.textContent = 'Loading logs…';
    try {
        const url = new URL('{{ route('servers.docker.logs', $server) }}', window.location.origin);
        url.searchParams.set('container', sel.value);
        url.searchParams.set('lines', lines.value || '200');
        if (since && since.value) url.searchParams.set('since_minutes', since.value);
        if (filter && filter.value) url.searchParams.set('filter', filter.value);
        const res = await fetch(url.toString(), { headers: { 'Accept': 'application/json' }});
        const data = await res.json();
        if (!res.ok || !data.ok) {
            out.textContent = data.message || 'Failed to load logs.';
            return;
        }
        out.textContent = data.logs || '';
        if (dl) {
            const dlUrl = new URL('{{ route('servers.docker.logs.download', $server) }}', window.location.origin);
            dlUrl.searchParams.set('container', sel.value);
            dlUrl.searchParams.set('lines', lines.value || '500');
            if (since && since.value) dlUrl.searchParams.set('since_minutes', since.value);
            if (filter && filter.value) dlUrl.searchParams.set('filter', filter.value);
            dl.href = dlUrl.toString();
        }
    } catch {
        out.textContent = 'Failed to load logs.';
    }
}

function dockerToggleStream() {
    const sel = document.getElementById('docker-container');
    const lines = document.getElementById('docker-lines');
    const out = document.getElementById('docker-logs');
    if (!sel || !lines || !out) return;

    if (dockerStream) {
        dockerStream.close();
        dockerStream = null;
        dockerSetMsg('Live stream stopped.', 'info');
        return;
    }
    if (!sel.value) {
        dockerSetMsg('Pick a container first.', 'error');
        return;
    }

    out.classList.remove('hidden');
    out.textContent = '';
    dockerSetMsg('Starting live stream…');

    const url = new URL('{{ route('servers.docker.logs.stream', $server) }}', window.location.origin);
    url.searchParams.set('container', sel.value);
    url.searchParams.set('tail', lines.value || '200');
    dockerStream = new EventSource(url.toString());

    dockerStream.addEventListener('info', (e) => {
        dockerSetMsg(e.data || 'Streaming…', 'ok');
    });
    dockerStream.addEventListener('data', (e) => {
        out.textContent += (e.data ?? '') + "\n";
        out.scrollTop = out.scrollHeight;
    });
    dockerStream.addEventListener('error', () => {
        dockerSetMsg('Live stream error (check executor).', 'error');
        dockerStream?.close();
        dockerStream = null;
    });
}

@include('servers.partials.pm2-scripts', ['server' => $server])

// ── systemd UI (executor / SSH) ───────────────────────────────────────────────
let systemdUnits = [];
let systemdStream = null;
function systemdSetMsg(text, kind = 'info') {
    const el = document.getElementById('systemd-msg');
    if (!el) return;
    el.classList.remove('hidden');
    el.className = 'text-xs ' + (kind === 'error' ? 'text-red-300' : kind === 'ok' ? 'text-emerald-300' : 'text-slate-400');
    el.textContent = text;
}

function systemdRender() {
    const sel = document.getElementById('systemd-unit');
    const tbody = document.getElementById('systemd-table');
    const suggestions = document.getElementById('systemd-watch-suggestions');
    if (!sel || !tbody) return;

    const watched = new Set(@json(($server->systemdWatches ?? collect())->pluck('unit')->values()));
    const canManage = {{ ($canManageServer ?? true) ? 'true' : 'false' }};
    const colSpan = canManage ? 6 : 5;

    sel.innerHTML = '';
    if (!systemdUnits.length) {
        sel.innerHTML = '<option value="">No units</option>';
    } else {
        systemdUnits.forEach(u => {
            const opt = document.createElement('option');
            opt.value = u.unit || '';
            opt.textContent = u.unit || 'unit';
            sel.appendChild(opt);
        });
    }

    if (suggestions) {
        suggestions.innerHTML = '';
        systemdUnits.forEach(u => {
            if (!u.unit) return;
            const opt = document.createElement('option');
            opt.value = u.unit;
            suggestions.appendChild(opt);
        });
    }

    tbody.innerHTML = '';
    if (!systemdUnits.length) {
        tbody.innerHTML = `<tr><td class="px-3 py-3 text-slate-500" colspan="${colSpan}">No services found.</td></tr>`;
        return;
    }

    systemdUnits.slice(0, 80).forEach(u => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-slate-800/20';
        const activeColor = (u.active === 'active') ? 'text-emerald-300' : (u.active === 'failed' ? 'text-red-300' : 'text-slate-400');
        const unit = u.unit || '';
        const already = watched.has(unit);
        let watchCell = '';
        if (canManage) {
            watchCell = already
                ? `<td class="px-3 py-2 text-right text-[11px] text-emerald-400/80">Watching</td>`
                : `<td class="px-3 py-2 text-right">
                    <button type="button" onclick="systemdWatchUnit(${JSON.stringify(unit)})"
                            class="rounded border border-slate-700 px-2 py-1 text-[11px] text-slate-300 hover:bg-slate-800">
                        Watch
                    </button>
                   </td>`;
        }
        tr.innerHTML = `
            <td class="px-3 py-2 text-slate-200 font-mono">${unit || '—'}</td>
            <td class="px-3 py-2 text-slate-500 hidden md:table-cell">${u.load || '—'}</td>
            <td class="px-3 py-2 ${activeColor}">${u.active || '—'}</td>
            <td class="px-3 py-2 text-slate-500 hidden lg:table-cell">${u.sub || '—'}</td>
            <td class="px-3 py-2 text-slate-500 hidden lg:table-cell">${u.desc || '—'}</td>
            ${watchCell}
        `;
        tbody.appendChild(tr);
    });
}

function systemdWatchUnit(unit) {
    const input = document.getElementById('systemd-watch-unit');
    const form = document.getElementById('systemd-watch-form');
    if (!input || !form || !unit) return;
    input.value = unit;
    form.submit();
}

async function systemdRefresh() {
    systemdSetMsg('Loading services…');
    try {
        const res = await fetch('{{ route('servers.systemd.services', $server) }}', { headers: { 'Accept': 'application/json' }, signal: AbortSignal.timeout(15000) });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            systemdSetMsg(data.message || 'Failed to load services.', 'error');
            return;
        }
        if (data.systemd === false) {
            systemdUnits = [];
            systemdRender();
            systemdSetMsg('systemd is not available on this server.', 'error');
            return;
        }
        systemdUnits = data.items || [];
        systemdRender();
        systemdSetMsg(`Loaded ${systemdUnits.length} services.`, 'ok');
    } catch {
        systemdSetMsg('Failed to load services.', 'error');
    }
}

async function systemdLoadJournal() {
    const sel = document.getElementById('systemd-unit');
    const lines = document.getElementById('systemd-lines');
    const since = document.getElementById('systemd-since');
    const filter = document.getElementById('systemd-filter');
    const dl = document.getElementById('systemd-download');
    const out = document.getElementById('systemd-journal');
    if (!sel || !lines || !out) return;
    if (!sel.value) {
        systemdSetMsg('Pick a unit first.', 'error');
        return;
    }
    out.classList.remove('hidden');
    out.textContent = 'Loading journal…';
    try {
        const url = new URL('{{ route('servers.systemd.journal', $server) }}', window.location.origin);
        url.searchParams.set('unit', sel.value);
        url.searchParams.set('lines', lines.value || '200');
        if (since && since.value) url.searchParams.set('since_minutes', since.value);
        if (filter && filter.value) url.searchParams.set('filter', filter.value);
        const res = await fetch(url.toString(), { headers: { 'Accept': 'application/json' }});
        const data = await res.json();
        if (!res.ok || !data.ok) {
            out.textContent = data.message || 'Failed to load journal.';
            return;
        }
        out.textContent = data.logs || '';
        if (dl) {
            const dlUrl = new URL('{{ route('servers.systemd.journal.download', $server) }}', window.location.origin);
            dlUrl.searchParams.set('unit', sel.value);
            dlUrl.searchParams.set('lines', lines.value || '500');
            if (since && since.value) dlUrl.searchParams.set('since_minutes', since.value);
            if (filter && filter.value) dlUrl.searchParams.set('filter', filter.value);
            dl.href = dlUrl.toString();
        }
    } catch {
        out.textContent = 'Failed to load journal.';
    }
}

function systemdToggleStream() {
    const sel = document.getElementById('systemd-unit');
    const lines = document.getElementById('systemd-lines');
    const out = document.getElementById('systemd-journal');
    if (!sel || !lines || !out) return;

    if (systemdStream) {
        systemdStream.close();
        systemdStream = null;
        systemdSetMsg('Live stream stopped.', 'info');
        return;
    }
    if (!sel.value) {
        systemdSetMsg('Pick a unit first.', 'error');
        return;
    }

    out.classList.remove('hidden');
    out.textContent = '';
    systemdSetMsg('Starting live stream…');

    const url = new URL('{{ route('servers.systemd.journal.stream', $server) }}', window.location.origin);
    url.searchParams.set('unit', sel.value);
    url.searchParams.set('lines', lines.value || '200');
    systemdStream = new EventSource(url.toString());

    systemdStream.addEventListener('info', (e) => {
        systemdSetMsg(e.data || 'Streaming…', 'ok');
    });
    systemdStream.addEventListener('data', (e) => {
        out.textContent += (e.data ?? '') + "\n";
        out.scrollTop = out.scrollHeight;
    });
    systemdStream.addEventListener('error', () => {
        systemdSetMsg('Live stream error (check executor).', 'error');
        systemdStream?.close();
        systemdStream = null;
    });
}

@endif

// ── Collect metrics on demand ────────────────────────────────────────────────
async function collectNow() {
    const btn = document.getElementById('collect-btn');
    const msg = document.getElementById('collect-msg');
    if (btn) { btn.disabled = true; btn.textContent = 'Collecting…'; }
    try {
        const res  = await fetch('{{ route('servers.collect-metrics', $server) }}', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
        });
        const data = await res.json();
        if (res.ok && data.ok) {
            // Update gauges immediately
            function bar(id, pct) {
                const el = document.getElementById(id);
                if (!el) return;
                el.style.width = Math.min(pct, 100) + '%';
                el.style.background = pct >= 85 ? '#ef4444' : pct >= 60 ? '#f59e0b' : '#22c55e';
            }
            const valCpu  = document.getElementById('val-cpu');
            const valRam  = document.getElementById('val-ram');
            const valDisk = document.getElementById('val-disk');
            if (valCpu)  valCpu.textContent  = data.cpu + '%';
            if (valRam)  valRam.textContent  = data.ram_pct + '%';
            if (valDisk) valDisk.textContent = data.disk_pct + '%';
            bar('bar-cpu',  data.cpu);
            bar('bar-ram',  data.ram_pct);
            bar('bar-disk', data.disk_pct);
            const ramAbs  = document.getElementById('val-ram-abs');
            const diskAbs = document.getElementById('val-disk-abs');
            if (ramAbs)  ramAbs.textContent  = Math.round(data.ram_used_mb).toLocaleString() + ' / ' + Math.round(data.ram_total_mb).toLocaleString() + ' MB';
            if (diskAbs) diskAbs.textContent = parseFloat(data.disk_used_gb).toFixed(1) + ' / ' + parseFloat(data.disk_total_gb).toFixed(1) + ' GB';
            if (data.swap_total_mb > 0 && data.swap_pct != null) {
                const valSwap = document.getElementById('val-swap');
                const swapAbs = document.getElementById('val-swap-abs');
                if (valSwap) valSwap.textContent = data.swap_pct + '%';
                if (swapAbs) swapAbs.textContent = Math.round(data.swap_used_mb).toLocaleString() + ' / ' + Math.round(data.swap_total_mb).toLocaleString() + ' MB';
                bar('bar-swap', data.swap_pct);
            }
            // Reload page after short delay so sparkline & gauges section appear if first time
            if (msg) { msg.textContent = 'Collected! Reloading…'; msg.className = 'mt-3 text-xs text-emerald-400'; }
            setTimeout(() => location.reload(), 1000);
        } else {
            if (msg) { msg.textContent = data.message || 'Collection failed.'; msg.className = 'mt-3 text-xs text-red-400'; }
            if (msg) msg.classList.remove('hidden');
        }
    } catch (e) {
        if (msg) { msg.textContent = 'Request error: ' + e.message; msg.className = 'mt-3 text-xs text-red-400'; msg.classList.remove('hidden'); }
    }
    if (btn) { btn.disabled = false; btn.textContent = btn.dataset.label || 'Collect metrics now'; }
}

// ── SSH test ──────────────────────────────────────────────────────────────────
async function testSsh() {
    const btn  = document.getElementById('ssh-test-btn');
    const dot  = document.getElementById('ssh-dot');
    const stat = document.getElementById('ssh-status');
    btn.disabled = true;
    dot.className = 'h-2 w-2 rounded-full bg-amber-400 animate-pulse';
    stat.textContent = 'Testing…';
    stat.classList.remove('hidden');
    try {
        const res  = await fetch('{{ route('servers.test-ssh', $server) }}', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' },
        });
        const data = await res.json();
        if (data.ok) {
            dot.className  = 'h-2 w-2 rounded-full bg-emerald-400';
            stat.textContent = 'Connected ✓';
            stat.className   = 'text-xs text-emerald-400';
        } else {
            dot.className  = 'h-2 w-2 rounded-full bg-red-400';
            stat.textContent = data.message || 'Failed';
            stat.className   = 'text-xs text-red-400';
        }
    } catch {
        dot.className  = 'h-2 w-2 rounded-full bg-red-400';
        stat.textContent = 'Error';
        stat.className   = 'text-xs text-red-400';
    }
    stat.classList.remove('hidden');
    btn.disabled = false;
}

@if($limits->can('ssh_terminal') && ! empty($quickCommandItems))
// ── Allow-listed quick commands (nginx, etc.) ─────────────────────────────────
async function runServerQuickCommand(action) {
    const panel = document.getElementById('quick-cmd-panel');
    const meta = document.getElementById('quick-cmd-meta');
    const outEl = document.getElementById('quick-cmd-output');
    const buttons = document.querySelectorAll('[data-quick-action]');
    if (!panel || !meta || !outEl) return;
    buttons.forEach((b) => { b.disabled = true; });
    panel.classList.remove('hidden');
    meta.textContent = 'Running…';
    meta.className = 'text-[11px] text-slate-500 mb-2';
    outEl.textContent = '';
    try {
        const res = await fetch('{{ route('servers.quick-command', $server) }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': CSRF,
            },
            body: JSON.stringify({ action }),
        });
        const data = await res.json().catch(() => ({}));
        const ok = !!data.ok;
        const summary = ok ? 'Success' : (data.message || 'Failed');
        meta.textContent = (ok ? '✓ ' : '✗ ') + summary;
        meta.className = ok ? 'text-[11px] text-emerald-400/90 mb-2' : 'text-[11px] text-red-400/90 mb-2';
        let text = (data.output != null && String(data.output).trim() !== '') ? String(data.output) : '';
        if (!text && data.message) {
            text = data.message;
        }
        outEl.textContent = text || '(no output)';
    } catch (e) {
        meta.textContent = '✗ Request failed';
        meta.className = 'text-[11px] text-red-400/90 mb-2';
        outEl.textContent = e.message || String(e);
    }
    buttons.forEach((b) => { b.disabled = false; });
}
@endif

// ── Sparkline ─────────────────────────────────────────────────────────────────
@if ($metrics->isNotEmpty())
@php
    $sparkData = $metrics->map(function ($m) {
        return [
            'cpu'  => round($m->cpu_percent ?? 0, 1),
            'ram'  => $m->ramPercent(),
            'disk' => $m->diskPercent(),
            'ts'   => $m->recorded_at->format('H:i'),
        ];
    })->values()->toArray();
@endphp
(function() {
    let currentData = {!! json_encode($sparkData) !!};
    let currentIoData = currentData.map(d => ({
        ts: d.ts,
        net_rx: 0,
        net_tx: 0,
        disk_read: 0,
        disk_write: 0,
    }));

    // Convert data series → {x,y} pixel coordinates, auto-scaled to data range
    function toPoints(data, key, w, h, pad) {
        const n = data.length;
        if (n === 0) return [];

        const vals  = data.map(d => d[key]);
        const vmin  = Math.min(...vals);
        const vmax  = Math.max(...vals);
        // If all values identical, draw a mid-height horizontal line
        const range = vmax - vmin;
        const lo    = range < 2 ? Math.max(0, vmin - 5)   : vmin;
        const hi    = range < 2 ? Math.min(100, vmax + 5) : vmax;
        const span  = hi - lo || 1;

        if (n === 1) {
            const y = pad.top + h * 0.5;
            return [{ x: pad.left, y }, { x: pad.left + w, y }];
        }
        return data.map((d, i) => ({
            x: pad.left + (i / (n - 1)) * w,
            y: pad.top  + h - ((d[key] - lo) / span) * h,
        }));
    }

    // Smooth bezier path through points (Catmull-Rom → cubic bezier)
    function smoothPath(ctx, pts) {
        if (pts.length < 2) return;
        ctx.moveTo(pts[0].x, pts[0].y);
        if (pts.length === 2) {
            ctx.lineTo(pts[1].x, pts[1].y);
            return;
        }
        for (let i = 0; i < pts.length - 1; i++) {
            const p0 = pts[Math.max(i - 1, 0)];
            const p1 = pts[i];
            const p2 = pts[i + 1];
            const p3 = pts[Math.min(i + 2, pts.length - 1)];
            const cp1x = p1.x + (p2.x - p0.x) / 6;
            const cp1y = p1.y + (p2.y - p0.y) / 6;
            const cp2x = p2.x - (p3.x - p1.x) / 6;
            const cp2y = p2.y - (p3.y - p1.y) / 6;
            ctx.bezierCurveTo(cp1x, cp1y, cp2x, cp2y, p2.x, p2.y);
        }
    }

    function drawChart(data) {
        const canvas = document.getElementById('sparkline');
        if (!canvas) return;
        const dpr  = window.devicePixelRatio || 1;
        const rect = canvas.getBoundingClientRect();
        canvas.width  = rect.width  * dpr;
        canvas.height = rect.height * dpr;
        const ctx = canvas.getContext('2d');
        ctx.scale(dpr, dpr);
        const W   = rect.width, H = rect.height;
        const pad = { top: 8, right: 4, bottom: 4, left: 4 };
        const w   = W - pad.left - pad.right;
        const h   = H - pad.top  - pad.bottom;
        if (!data.length) return;

        // Subtle grid lines at top / mid / bottom of canvas
        ctx.strokeStyle = 'rgba(255,255,255,0.05)';
        ctx.lineWidth   = 1;
        [0.25, 0.5, 0.75].forEach(frac => {
            const y = pad.top + h * frac;
            ctx.beginPath(); ctx.moveTo(pad.left, y); ctx.lineTo(pad.left + w, y); ctx.stroke();
        });

        // Draw one series: filled area + smooth stroke
        function drawSeries(key, strokeColor, fillColor) {
            const pts = toPoints(data, key, w, h, pad);
            if (!pts.length) return;
            const bottom = pad.top + h;

            // Filled area
            ctx.beginPath();
            smoothPath(ctx, pts);
            ctx.lineTo(pts[pts.length - 1].x, bottom);
            ctx.lineTo(pts[0].x, bottom);
            ctx.closePath();
            ctx.fillStyle = fillColor;
            ctx.fill();

            // Smooth stroke on top
            ctx.beginPath();
            smoothPath(ctx, pts);
            ctx.strokeStyle = strokeColor;
            ctx.lineWidth   = 2;
            ctx.lineJoin    = 'round';
            ctx.lineCap     = 'round';
            ctx.stroke();

            // Dot at last point
            const last = pts[pts.length - 1];
            ctx.beginPath();
            ctx.arc(last.x, last.y, 3, 0, Math.PI * 2);
            ctx.fillStyle = strokeColor;
            ctx.fill();
        }

        drawSeries('disk', '#f59e0b', 'rgba(245,158,11,0.06)');
        drawSeries('ram',  '#38bdf8', 'rgba(56,189,248,0.08)');
        drawSeries('cpu',  '#22c55e', 'rgba(34,197,94,0.10)');

        // Timestamp labels (first + last)
        if (data.length >= 2) {
            ctx.fillStyle  = 'rgba(148,163,184,0.5)';
            ctx.font       = `${10 * dpr / dpr}px monospace`;
            ctx.textAlign  = 'left';
            ctx.fillText(data[0].ts, pad.left + 2, H - 1);
            ctx.textAlign  = 'right';
            ctx.fillText(data[data.length - 1].ts, pad.left + w - 2, H - 1);
        }
    }

    function drawIoChart(data) {
        const canvas = document.getElementById('iochart');
        if (!canvas) return;
        const dpr  = window.devicePixelRatio || 1;
        const rect = canvas.getBoundingClientRect();
        canvas.width  = rect.width  * dpr;
        canvas.height = rect.height * dpr;
        const ctx = canvas.getContext('2d');
        ctx.scale(dpr, dpr);
        const W   = rect.width, H = rect.height;
        const pad = { top: 8, right: 4, bottom: 4, left: 4 };
        const w   = W - pad.left - pad.right;
        const h   = H - pad.top  - pad.bottom;
        if (!data.length) return;

        // Grid
        ctx.strokeStyle = 'rgba(255,255,255,0.05)';
        ctx.lineWidth   = 1;
        [0.25, 0.5, 0.75].forEach(frac => {
            const y = pad.top + h * frac;
            ctx.beginPath(); ctx.moveTo(pad.left, y); ctx.lineTo(pad.left + w, y); ctx.stroke();
        });

        function drawSeries(key, strokeColor, fillColor) {
            const pts = toPoints(data, key, w, h, pad);
            if (!pts.length) return;
            const bottom = pad.top + h;
            ctx.beginPath();
            smoothPath(ctx, pts);
            ctx.lineTo(pts[pts.length - 1].x, bottom);
            ctx.lineTo(pts[0].x, bottom);
            ctx.closePath();
            ctx.fillStyle = fillColor;
            ctx.fill();

            ctx.beginPath();
            smoothPath(ctx, pts);
            ctx.strokeStyle = strokeColor;
            ctx.lineWidth   = 2;
            ctx.lineJoin    = 'round';
            ctx.lineCap     = 'round';
            ctx.stroke();
        }

        // Net rx/tx and disk r/w (KB/s)
        drawSeries('disk_write', '#06b6d4', 'rgba(6,182,212,0.06)');
        drawSeries('disk_read',  '#22d3ee', 'rgba(34,211,238,0.08)');
        drawSeries('net_tx',     '#a855f7', 'rgba(168,85,247,0.06)');
        drawSeries('net_rx',     '#d946ef', 'rgba(217,70,239,0.08)');
    }

    drawChart(currentData);
    drawIoChart(currentIoData);
    window.addEventListener('resize', () => { drawChart(currentData); drawIoChart(currentIoData); });

    // Live gauge + chart auto-refresh every 60 s
    async function refreshMetrics() {
        try {
            const res  = await fetch('{{ route('servers.metrics-json', $server) }}');
            const data = await res.json();
            if (!data.length) return;
            currentData = data; // keep in sync for resize redraws
            const latest = data[data.length - 1];
            currentIoData = data.map(d => ({
                ts: (d.ts || '').toString().slice(11,16),
                net_rx: parseFloat(d.net_rx_kbps || 0),
                net_tx: parseFloat(d.net_tx_kbps || 0),
                disk_read: parseFloat(d.disk_read_kbps || 0),
                disk_write: parseFloat(d.disk_write_kbps || 0),
            }));

            function bar(id, pct) {
                const el = document.getElementById(id);
                if (!el) return;
                el.style.width = Math.min(pct, 100) + '%';
                el.style.background = pct >= 85 ? '#ef4444' : pct >= 60 ? '#f59e0b' : '#22c55e';
            }

            const cpu  = document.getElementById('val-cpu');
            const ram  = document.getElementById('val-ram');
            const disk = document.getElementById('val-disk');
            if (cpu)  cpu.textContent  = latest.cpu + '%';
            if (ram)  ram.textContent  = latest.ram_pct + '%';
            if (disk) disk.textContent = latest.disk_pct + '%';
            bar('bar-cpu',  latest.cpu);
            bar('bar-ram',  latest.ram_pct);
            bar('bar-disk', latest.disk_pct);

            const ramAbs  = document.getElementById('val-ram-abs');
            const diskAbs = document.getElementById('val-disk-abs');
            if (ramAbs)  ramAbs.textContent  = Math.round(latest.ram_used_mb).toLocaleString() + ' / ' + Math.round(latest.ram_total_mb).toLocaleString() + ' MB';
            if (diskAbs) diskAbs.textContent = parseFloat(latest.disk_used_gb).toFixed(1) + ' / ' + parseFloat(latest.disk_total_gb).toFixed(1) + ' GB';
            if ((latest.swap_total_mb || 0) > 0 && latest.swap_pct != null) {
                const valSwap = document.getElementById('val-swap');
                const swapAbs = document.getElementById('val-swap-abs');
                if (valSwap) valSwap.textContent = latest.swap_pct + '%';
                if (swapAbs) swapAbs.textContent = Math.round(latest.swap_used_mb).toLocaleString() + ' / ' + Math.round(latest.swap_total_mb).toLocaleString() + ' MB';
                bar('bar-swap', latest.swap_pct);
            }

            // Update reading count label
            const countEl = document.getElementById('reading-count');
            if (countEl) countEl.textContent = data.length + ' reading' + (data.length !== 1 ? 's' : '');

            drawChart(data);
            drawIoChart(currentIoData);
        } catch {}
        setTimeout(refreshMetrics, 60_000);
    }
    setTimeout(refreshMetrics, 60_000);
})();
@endif
</script>
@endsection
