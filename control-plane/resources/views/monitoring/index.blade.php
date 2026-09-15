@extends('layouts.app')

@section('title', 'Monitoring')
@section('description', 'Account-wide monitoring defaults and per-server status.')

@section('breadcrumb')
    <span class="text-slate-400 text-sm">Monitoring</span>
@endsection

@section('content')
<div class="w-full space-y-6">
    @if (session('status'))
        <div class="panel border-sky-500/25 bg-sky-500/5 px-4 py-3 text-sm text-sky-100">
            {{ session('status') }}
        </div>
    @endif
    @if (session('error'))
        <div class="panel border-red-500/25 bg-red-500/5 px-4 py-3 text-sm text-red-100">
            {{ session('error') }}
        </div>
    @endif

    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Monitoring</h1>
            <p class="mt-1 text-sm text-slate-400 max-w-2xl">
                Set defaults once for every server, then drill into a server for Docker/PM2 watches.
                Alert email is account-wide.
            </p>
        </div>
        <a href="{{ route('uptime.index') }}" class="btn-secondary-sm">Uptime checks →</a>
    </div>

    {{-- Alert email --}}
    <div class="panel p-5 space-y-3">
        <div>
            <h2 class="text-sm font-semibold text-slate-200">Alert email</h2>
            <p class="text-[11px] text-slate-500 mt-0.5">Used for host, uptime, Docker/PM2, and log alerts on all servers.</p>
        </div>
        <form method="POST" action="{{ route('monitoring.alert-email') }}" class="flex flex-wrap items-end gap-3">
            @csrf
            @method('PUT')
            <div class="space-y-1 flex-1 min-w-64">
                <label class="text-[10px] text-slate-400 uppercase tracking-wider" for="alert_email">Email</label>
                <input id="alert_email" name="alert_email" type="email"
                       value="{{ old('alert_email', $user->alert_email) }}"
                       placeholder="{{ $user->email }}"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500">
                <p class="text-[11px] text-slate-500">Blank = {{ $user->email }}</p>
            </div>
            <button type="submit" class="btn-primary-sm">Save</button>
        </form>
    </div>

    @if(! $canAlerts)
        @include('partials.plan-gate', [
            'feature' => 'alerts',
            'label' => 'Monitoring',
            'description' => 'Upgrade to Starter or Pro to enable host alerts, uptime, and account-wide monitoring defaults.',
        ])
    @elseif($servers->isEmpty())
        @include('partials.empty-state', [
            'title' => 'No servers yet',
            'description' => 'Add a server first, then turn on monitoring for the whole account from here.',
            'icon' => 'M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2',
            'ctaHref' => route('servers.index'),
            'ctaLabel' => 'Servers',
        ])
    @else
        {{-- Bulk actions --}}
        <form method="POST" action="{{ route('monitoring.apply') }}" id="monitoring-bulk-form" class="space-y-4">
            @csrf
            <div class="panel p-5 space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-200">Apply to servers</h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Leave all unchecked to apply to every server. Tick rows below to limit the batch.
                        </p>
                    </div>
                    @if($canManage)
                    <div class="flex flex-wrap gap-2">
                        <button type="submit" name="action" value="host_alerts"
                                class="btn-primary-sm"
                                @if($missingHost === 0) title="Already on for all — safe to re-run" @endif>
                            Enable host alerts{{ $missingHost > 0 ? " ({$missingHost} need it)" : '' }}
                        </button>
                        <button type="submit" name="action" value="project_uptime"
                                class="btn-secondary-sm"
                                @if($missingUptime === 0) title="No missing project health URLs" @endif>
                            Add project uptime{{ $missingUptime > 0 ? " ({$missingUptime})" : '' }}
                        </button>
                    </div>
                    @endif
                </div>
                <p class="text-[11px] text-slate-500">
                    Host alerts = CPU / RAM / disk &gt; 90% + unreachable. Project uptime = HTTP checks from each project’s health URL or domain.
                    Docker/PM2 log watches stay per-server (Scan on the server page).
                </p>
            </div>

            <div class="panel overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-slate-900/80 border-b border-slate-800 text-left text-slate-500">
                        <tr>
                            @if($canManage)
                            <th class="px-4 py-3 w-10">
                                <input type="checkbox" id="monitoring-select-all"
                                       class="h-3.5 w-3.5 rounded border-slate-600 bg-slate-800 text-emerald-500"
                                       title="Select all">
                            </th>
                            @endif
                            <th class="px-4 py-3 font-medium text-xs uppercase tracking-wider">Server</th>
                            <th class="px-4 py-3 font-medium text-xs uppercase tracking-wider">Metrics</th>
                            <th class="px-4 py-3 font-medium text-xs uppercase tracking-wider">Host alerts</th>
                            <th class="px-4 py-3 font-medium text-xs uppercase tracking-wider">Uptime</th>
                            <th class="px-4 py-3 font-medium text-xs uppercase tracking-wider">Log alerts</th>
                            <th class="px-4 py-3 font-medium text-xs uppercase tracking-wider text-right">Setup</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70">
                        @foreach($rows as $row)
                            @php $server = $row['server']; @endphp
                            <tr class="hover:bg-slate-800/20 transition-colors">
                                @if($canManage)
                                <td class="px-4 py-3">
                                    <input type="checkbox" name="server_ids[]" value="{{ $server->id }}"
                                           class="monitoring-server-check h-3.5 w-3.5 rounded border-slate-600 bg-slate-800 text-emerald-500">
                                </td>
                                @endif
                                <td class="px-4 py-3">
                                    <a href="{{ route('servers.show', $server) }}" class="font-medium text-slate-100 hover:text-sky-300">
                                        {{ $server->name }}
                                    </a>
                                    <div class="text-[11px] text-slate-500 font-mono">{{ $server->host }}</div>
                                </td>
                                <td class="px-4 py-3 text-slate-400 text-xs">
                                    @if(! $row['has_metrics'])
                                        <span class="text-amber-300/90">No data yet</span>
                                    @elseif(($row['metrics_age_seconds'] ?? 0) > 900)
                                        <span class="text-amber-300/90">Stale ({{ gmdate('H:i:s', (int) $row['metrics_age_seconds']) }})</span>
                                    @else
                                        <span class="text-emerald-300/90">Fresh</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if($row['host_alerts_ready'])
                                        <span class="inline-flex items-center rounded-full border border-emerald-500/20 bg-emerald-500/10 px-2 py-0.5 text-xs font-semibold text-emerald-200">On</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full border border-amber-500/20 bg-amber-500/10 px-2 py-0.5 text-xs font-semibold text-amber-200">Needs setup</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-slate-300">
                                    {{ $row['uptime_checks'] }}
                                    @if($row['projects_missing_uptime'] > 0)
                                        <span class="text-[11px] text-amber-300/90 ml-1">+{{ $row['projects_missing_uptime'] }} missing</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-slate-300">{{ $row['log_alerts'] }}</td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ $row['setup_href'] }}" class="text-xs text-emerald-400 hover:text-emerald-300">Scan / Docker →</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </form>
    @endif
</div>

@if($canAlerts && $canManage && $servers->isNotEmpty())
<script>
document.getElementById('monitoring-select-all')?.addEventListener('change', (e) => {
    document.querySelectorAll('.monitoring-server-check').forEach((el) => {
        el.checked = e.target.checked;
    });
});
</script>
@endif
@endsection
