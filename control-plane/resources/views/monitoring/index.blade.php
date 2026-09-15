@extends('layouts.app')

@section('title', 'Monitoring')
@section('description', 'Account-wide monitoring and per-server status.')

@section('breadcrumb')
    <span class="text-sm text-slate-400">Monitoring</span>
@endsection

@section('topbar-actions')
    <a href="{{ route('uptime.index') }}" class="btn-secondary-sm">Uptime</a>
    @if($canAlerts && $canManage && $servers->isNotEmpty())
        <form method="POST" action="{{ route('monitoring.apply') }}" id="monitoring-top-host" class="inline">
            @csrf
            <input type="hidden" name="action" value="host_alerts">
            <div id="monitoring-top-host-ids"></div>
            <button type="submit" class="btn-primary-sm">Enable host alerts</button>
        </form>
        <form method="POST" action="{{ route('monitoring.apply') }}" id="monitoring-top-uptime" class="inline">
            @csrf
            <input type="hidden" name="action" value="project_uptime">
            <div id="monitoring-top-uptime-ids"></div>
            <button type="submit" class="btn-secondary-sm">Add project uptime</button>
        </form>
    @endif
@endsection

@section('content')
<div class="w-full space-y-6">
    @if (session('status'))
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 px-4 py-3 text-sm text-slate-300">
            {{ session('status') }}
        </div>
    @endif
    @if (session('error'))
        <div class="rounded-xl border border-red-500/30 bg-red-950/30 px-4 py-3 text-sm text-red-300">
            {{ session('error') }}
        </div>
    @endif

    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Monitoring</h1>
            <p class="mt-1 text-sm text-slate-400">
                Defaults for every server. Open a server for Docker and PM2 watches.
            </p>
        </div>

        <form method="POST" action="{{ route('monitoring.alert-email') }}" class="flex items-center gap-2 shrink-0">
            @csrf
            @method('PUT')
            <label for="alert_email" class="sr-only">Alert email</label>
            <input id="alert_email" name="alert_email" type="email"
                   value="{{ old('alert_email', $user->alert_email) }}"
                   placeholder="Alerts → {{ $user->email }}"
                   class="w-56 sm:w-64 rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500">
            <button type="submit" class="rounded-lg border border-slate-700 px-2.5 py-1.5 text-[11px] text-slate-300 hover:border-slate-500 hover:text-slate-100 transition-colors">
                Save
            </button>
        </form>
    </div>

    @if(! $canAlerts)
        @include('partials.plan-gate', [
            'feature' => 'alerts',
            'label' => 'Monitoring',
            'description' => 'Upgrade to Starter or Pro for host alerts and account-wide defaults.',
        ])
    @elseif($servers->isEmpty())
        @include('partials.empty-state', [
            'title' => 'No servers yet',
            'description' => 'Connect a server, then turn on monitoring from here.',
            'icon' => 'M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2',
            'ctaHref' => route('servers.index'),
            'ctaLabel' => 'Servers',
        ])
    @else
        <form method="POST" action="{{ route('monitoring.apply') }}" id="monitoring-bulk-form">
            @csrf
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-800 text-xs text-slate-500">
                            @if($canManage)
                            <th class="px-5 py-3 w-10">
                                <input type="checkbox" id="monitoring-select-all"
                                       class="h-3.5 w-3.5 rounded border-slate-600 bg-slate-900 text-sky-500"
                                       title="Select all (empty = all servers)">
                            </th>
                            @endif
                            <th class="px-5 py-3 text-left font-medium">Server</th>
                            <th class="px-5 py-3 text-left font-medium">Metrics</th>
                            <th class="px-5 py-3 text-left font-medium">Host alerts</th>
                            <th class="px-5 py-3 text-left font-medium">Uptime</th>
                            <th class="px-5 py-3 text-left font-medium">Log alerts</th>
                            <th class="px-5 py-3 text-right font-medium"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        @foreach($rows as $row)
                            @php $server = $row['server']; @endphp
                            <tr class="hover:bg-slate-800/30 transition-colors">
                                @if($canManage)
                                <td class="px-5 py-3">
                                    <input type="checkbox" name="server_ids[]" value="{{ $server->id }}"
                                           class="monitoring-server-check h-3.5 w-3.5 rounded border-slate-600 bg-slate-900 text-sky-500">
                                </td>
                                @endif
                                <td class="px-5 py-3">
                                    <a href="{{ route('servers.show', $server) }}" class="text-xs font-medium text-slate-100 hover:text-emerald-300 transition-colors">
                                        {{ $server->name }}
                                    </a>
                                    <div class="font-mono text-[11px] text-slate-500 mt-0.5">{{ $server->host }}</div>
                                </td>
                                <td class="px-5 py-3 text-xs text-slate-400">
                                    @if(! $row['has_metrics'])
                                        —
                                    @elseif(($row['metrics_age_seconds'] ?? 0) > 900)
                                        Stale
                                    @else
                                        OK
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-xs {{ $row['host_alerts_ready'] ? 'text-slate-300' : 'text-slate-500' }}">
                                    {{ $row['host_alerts_ready'] ? 'On' : 'Off' }}
                                </td>
                                <td class="px-5 py-3 text-xs text-slate-300">
                                    {{ $row['uptime_checks'] }}
                                    @if($row['projects_missing_uptime'] > 0)
                                        <span class="text-slate-500"> / {{ $row['uptime_checks'] + $row['projects_missing_uptime'] }}</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-xs text-slate-300">{{ $row['log_alerts'] }}</td>
                                <td class="px-5 py-3 text-right">
                                    <a href="{{ $row['setup_href'] }}"
                                       class="inline-flex items-center rounded-lg border border-slate-700 px-2.5 py-1 text-[11px] text-slate-300 hover:border-slate-500 hover:text-slate-100 transition-colors">
                                        Setup
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($canManage)
            <p class="mt-3 text-[11px] text-slate-600">
                Top actions apply to selected rows, or every server if none are selected.
                Host alerts cover CPU, RAM, disk, and unreachable. Project uptime uses each project’s health URL.
            </p>
            @endif
        </form>
    @endif
</div>

@if($canAlerts && $canManage && $servers->isNotEmpty())
<script>
(function () {
    const checks = () => [...document.querySelectorAll('.monitoring-server-check')];
    const selectedIds = () => checks().filter((el) => el.checked).map((el) => el.value);

    document.getElementById('monitoring-select-all')?.addEventListener('change', (e) => {
        checks().forEach((el) => { el.checked = e.target.checked; });
    });

    function syncHiddenIds(containerId) {
        const box = document.getElementById(containerId);
        if (!box) return;
        box.innerHTML = '';
        selectedIds().forEach((id) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'server_ids[]';
            input.value = id;
            box.appendChild(input);
        });
    }

    document.getElementById('monitoring-top-host')?.addEventListener('submit', () => {
        syncHiddenIds('monitoring-top-host-ids');
    });
    document.getElementById('monitoring-top-uptime')?.addEventListener('submit', () => {
        syncHiddenIds('monitoring-top-uptime-ids');
    });
})();
</script>
@endif
@endsection
