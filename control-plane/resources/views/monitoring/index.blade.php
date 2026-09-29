@extends('layouts.app')

@section('title', 'Monitoring')
@section('description', 'Account-wide monitoring and per-server status.')

@section('breadcrumb')
    <span class="text-sm text-slate-400">Monitoring</span>
@endsection

@section('topbar-actions')
    @if(config('stackpilot.observatory_url'))
        <a href="{{ route('observatory.handoff') }}" class="btn-secondary-sm" title="Open Observatory without signing in again">
            Open Observatory
        </a>
    @endif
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

    <div>
        <h1 class="text-xl font-semibold text-slate-50">Monitoring</h1>
        <p class="mt-1 text-sm text-slate-400">
            Account-wide alert delivery for every server. Use Setup on a row for watches — not for how you get notified.
        </p>
    </div>

    <form method="POST" action="{{ route('monitoring.alert-email') }}"
          class="rounded-xl border border-slate-800 bg-slate-900/50 p-4 sm:p-5 space-y-4">
        @csrf
        @method('PUT')
        <input type="hidden" name="alert_channels_present" value="1">

        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-100">Alert delivery</h2>
                <p class="mt-0.5 text-[11px] text-slate-500">One setup for all servers — email, Slack, Discord. In-app bell is always on.</p>
            </div>
            <button type="submit" class="rounded-lg border border-slate-700 px-3 py-1.5 text-[11px] text-slate-300 hover:border-slate-500 hover:text-slate-100 transition-colors shrink-0">
                Save delivery settings
            </button>
        </div>

        <div class="grid gap-3 sm:grid-cols-3">
            <label class="flex items-start gap-2.5 rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2.5 cursor-pointer">
                <input type="checkbox" name="alert_channel_email" value="1"
                       @checked(old('alert_channel_email', $user->alert_channel_email ?? $user->infra_email_enabled ?? true))
                       class="mt-0.5 h-3.5 w-3.5 rounded border-slate-600 bg-slate-950 text-sky-500">
                <span>
                    <span class="block text-xs font-medium text-slate-200">Email</span>
                    <span class="block text-[11px] text-slate-500 mt-0.5">Summaries + downtime mail</span>
                </span>
            </label>
            <label class="flex items-start gap-2.5 rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2.5 cursor-pointer">
                <input type="checkbox" name="alert_channel_slack" value="1"
                       @checked(old('alert_channel_slack', $user->alert_channel_slack ?? false))
                       class="mt-0.5 h-3.5 w-3.5 rounded border-slate-600 bg-slate-950 text-sky-500">
                <span>
                    <span class="block text-xs font-medium text-slate-200">Slack</span>
                    <span class="block text-[11px] text-slate-500 mt-0.5">Incoming webhook for all servers</span>
                </span>
            </label>
            <label class="flex items-start gap-2.5 rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2.5 cursor-pointer">
                <input type="checkbox" name="alert_channel_discord" value="1"
                       @checked(old('alert_channel_discord', $user->alert_channel_discord ?? false))
                       class="mt-0.5 h-3.5 w-3.5 rounded border-slate-600 bg-slate-950 text-sky-500">
                <span>
                    <span class="block text-xs font-medium text-slate-200">Discord</span>
                    <span class="block text-[11px] text-slate-500 mt-0.5">Webhook for all servers</span>
                </span>
            </label>
        </div>

        <div class="grid gap-3 lg:grid-cols-2">
            <div class="space-y-1">
                <label for="alert_email" class="block text-[11px] font-medium text-slate-400">Alert email</label>
                <input id="alert_email" name="alert_email" type="email"
                       value="{{ old('alert_email', $user->alert_email) }}"
                       placeholder="{{ $user->email }}"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500">
            </div>
            <div class="space-y-1">
                <label for="infra_email_digest_minutes" class="block text-[11px] font-medium text-slate-400">Email summary every</label>
                <select id="infra_email_digest_minutes" name="infra_email_digest_minutes"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500">
                    @php
                        $digestMins = (int) old('infra_email_digest_minutes', $user->infra_email_digest_minutes ?? 30);
                        $digestOptions = [15 => '15 minutes', 30 => '30 minutes', 60 => '1 hour', 120 => '2 hours', 240 => '4 hours', 720 => '12 hours'];
                        if (! array_key_exists($digestMins, $digestOptions) && $digestMins >= 5) {
                            $digestOptions[$digestMins] = $digestMins.' minutes';
                            ksort($digestOptions);
                        }
                    @endphp
                    @foreach($digestOptions as $mins => $label)
                        <option value="{{ $mins }}" @selected($digestMins === $mins)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="space-y-1 lg:col-span-2">
                <label for="unreachable_alert_cooldown_minutes" class="block text-[11px] font-medium text-slate-400">Unreachable reminder every</label>
                <select id="unreachable_alert_cooldown_minutes" name="unreachable_alert_cooldown_minutes"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500">
                    @php
                        $unreachableMins = (int) old('unreachable_alert_cooldown_minutes', $user->unreachable_alert_cooldown_minutes ?? 360);
                        $unreachableOptions = [
                            60 => '1 hour',
                            120 => '2 hours',
                            240 => '4 hours',
                            360 => '6 hours',
                            720 => '12 hours',
                            1440 => '24 hours',
                        ];
                        if (! array_key_exists($unreachableMins, $unreachableOptions) && $unreachableMins >= 60) {
                            $unreachableOptions[$unreachableMins] = $unreachableMins.' minutes';
                            ksort($unreachableOptions);
                        }
                    @endphp
                    @foreach($unreachableOptions as $mins => $label)
                        <option value="{{ $mins }}" @selected($unreachableMins === $mins)>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="text-[11px] text-slate-600">First alert still fires after a few failed collects. This only spaces follow-up reminders while the host stays down.</p>
            </div>
            <div class="space-y-1">
                <label for="alert_slack_webhook" class="block text-[11px] font-medium text-slate-400">Slack webhook URL</label>
                <input id="alert_slack_webhook" name="alert_slack_webhook" type="url"
                       value="{{ old('alert_slack_webhook', $user->alert_slack_webhook) }}"
                       placeholder="https://hooks.slack.com/services/…"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500 font-mono">
                @error('alert_slack_webhook')<p class="text-[11px] text-red-400">{{ $message }}</p>@enderror
            </div>
            <div class="space-y-1">
                <label for="alert_discord_webhook" class="block text-[11px] font-medium text-slate-400">Discord webhook URL</label>
                <input id="alert_discord_webhook" name="alert_discord_webhook" type="url"
                       value="{{ old('alert_discord_webhook', $user->alert_discord_webhook) }}"
                       placeholder="https://discord.com/api/webhooks/…"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-slate-500 font-mono">
                @error('alert_discord_webhook')<p class="text-[11px] text-red-400">{{ $message }}</p>@enderror
            </div>
        </div>

        <p class="text-[11px] text-slate-600">
            Tip: turn <span class="text-slate-400">Email</span> off and use Slack/Discord to stay under mail limits.
            Unreachable / downtime still use your enabled channels for the first alert, then follow the reminder interval above.
            Per-group channels (Servers → Manage groups) override these defaults for servers in that group.
        </p>
    </form>

    @if(! $canAlerts)
        @include('partials.plan-gate', [
            'feature' => 'alerts',
            'label' => 'Monitoring',
            'description' => 'Upgrade to Starter or Pro for host alerts and account-wide defaults.',
        ])
    @elseif($servers->isEmpty())
        @include('partials.empty-state', [
            'title' => empty($groupFilter) ? 'No servers yet' : 'No servers in this group',
            'description' => empty($groupFilter)
                ? 'Connect a server, then turn on monitoring from here.'
                : 'Try another group filter from Servers, or clear the filter.',
            'icon' => 'M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2',
            'ctaHref' => empty($groupFilter) ? route('servers.index') : route('monitoring.index'),
            'ctaLabel' => empty($groupFilter) ? 'Servers' : 'Show all',
        ])
    @else
        @if(($serverGroups ?? collect())->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('monitoring.index') }}"
                   class="rounded-lg border px-2.5 py-1 text-[11px] transition-colors {{ empty($groupFilter) ? 'border-sky-500/40 bg-sky-500/10 text-sky-300' : 'border-slate-700 text-slate-400 hover:border-slate-500 hover:text-slate-200' }}">
                    All
                </a>
                <a href="{{ route('monitoring.index', ['group' => 'none']) }}"
                   class="rounded-lg border px-2.5 py-1 text-[11px] transition-colors {{ ($groupFilter ?? null) === 'none' ? 'border-sky-500/40 bg-sky-500/10 text-sky-300' : 'border-slate-700 text-slate-400 hover:border-slate-500 hover:text-slate-200' }}">
                    Ungrouped
                </a>
                @foreach($serverGroups as $group)
                    <a href="{{ route('monitoring.index', ['group' => $group->id]) }}"
                       class="rounded-lg border px-2.5 py-1 text-[11px] transition-colors {{ (string) ($groupFilter ?? '') === (string) $group->id ? 'border-sky-500/40 bg-sky-500/10 text-sky-300' : 'border-slate-700 text-slate-400 hover:border-slate-500 hover:text-slate-200' }}">
                        {{ $group->name }}
                    </a>
                @endforeach
            </div>
        @endif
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
                            <th class="px-5 py-3 text-left font-medium">Group</th>
                            <th class="px-5 py-3 text-left font-medium min-w-[14rem]">Metrics</th>
                            <th class="px-5 py-3 text-left font-medium">Host alerts</th>
                            <th class="px-5 py-3 text-left font-medium">Uptime</th>
                            <th class="px-5 py-3 text-left font-medium">Log alerts</th>
                            <th class="px-5 py-3 text-right font-medium"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        @foreach($rows as $row)
                            @php $server = $row['server']; @endphp
                            <tr class="hover:bg-slate-800/30 transition-colors" data-server-row="{{ $server->id }}">
                                @if($canManage)
                                <td class="px-5 py-3">
                                    <input type="checkbox" name="server_ids[]" value="{{ $server->id }}"
                                           class="monitoring-server-check h-3.5 w-3.5 rounded border-slate-600 bg-slate-900 text-sky-500">
                                </td>
                                @endif
                                <td class="px-5 py-3">
                                    <a href="{{ $row['server_href'] }}" class="text-xs font-medium text-slate-100 hover:text-emerald-300 transition-colors">
                                        {{ $server->name }}
                                    </a>
                                    <div class="font-mono text-[11px] text-slate-500 mt-0.5">{{ $server->host }}</div>
                                </td>
                                <td class="px-5 py-3 text-xs text-slate-400">
                                    {{ $server->group?->name ?? '—' }}
                                </td>
                                <td class="px-5 py-3">
                                    @if(! $row['has_metrics'])
                                        <span class="text-xs text-slate-500">—</span>
                                    @else
                                        @php
                                            $age = (int) ($row['metrics_age_seconds'] ?? 0);
                                            $stale = $age > 900;
                                            $spark = $row['sparkline'] ?? [];
                                        @endphp
                                        <div class="flex items-center gap-3 min-w-[13rem]">
                                            <a href="{{ $row['server_href'] }}" class="block w-[9.5rem] shrink-0" title="Open server metrics">
                                                @if(count($spark) >= 1)
                                                    <canvas
                                                        class="monitoring-spark h-9 w-full"
                                                        width="152"
                                                        height="36"
                                                        data-server-id="{{ $server->id }}"
                                                        aria-hidden="true"></canvas>
                                                @else
                                                    <div class="h-9 w-full rounded bg-slate-950/40"></div>
                                                @endif
                                            </a>
                                            <div class="min-w-0 leading-tight">
                                                <div class="flex flex-wrap gap-x-2 gap-y-0.5 font-mono text-[10px]">
                                                    <span class="text-emerald-400">{{ $row['cpu'] }}%</span>
                                                    <span class="text-sky-400">{{ $row['ram'] }}%</span>
                                                    <span class="text-amber-400">{{ $row['disk'] }}%</span>
                                                </div>
                                                <div class="mt-0.5 text-[10px] {{ $stale ? 'text-amber-500/90' : 'text-slate-600' }}">
                                                    {{ $stale ? 'Stale' : 'OK' }}
                                                    <span class="text-slate-600">· CPU / RAM / Disk</span>
                                                </div>
                                            </div>
                                        </div>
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
                                    @if($canManage)
                                    <button type="button"
                                            class="inline-flex items-center rounded-lg border border-slate-700 px-2.5 py-1 text-[11px] text-slate-300 hover:border-slate-500 hover:text-slate-100 transition-colors"
                                            data-setup-open
                                            data-server-name="{{ $server->name }}"
                                            data-server-host="{{ $server->host }}"
                                            data-suggestions-url="{{ $row['suggestions_url'] }}"
                                            data-apply-url="{{ $row['apply_url'] }}"
                                            data-server-href="{{ $row['server_href'] }}">
                                        Setup
                                    </button>
                                    @else
                                    <a href="{{ $row['server_href'] }}"
                                       class="inline-flex items-center rounded-lg border border-slate-700 px-2.5 py-1 text-[11px] text-slate-300 hover:border-slate-500 hover:text-slate-100 transition-colors">
                                        View
                                    </a>
                                    @endif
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

@if($canAlerts && $servers->isNotEmpty())
@php
    $sparkPayload = collect($rows)->mapWithKeys(
        fn ($row) => [(string) $row['server']->id => $row['sparkline'] ?? []]
    )->all();
@endphp
<script>
window.__monitoringSparks = @json($sparkPayload);
(function () {
    const sparks = window.__monitoringSparks || {};
    const light = document.documentElement.getAttribute('data-theme') === 'light';
    const grid = light ? 'rgba(15,23,42,0.08)' : 'rgba(255,255,255,0.06)';

    function toPoints(data, key, w, h, pad) {
        const n = data.length;
        if (n === 0) return [];
        const lo = 0;
        const hi = 100;
        const span = hi - lo;
        if (n === 1) {
            const y = pad.top + h - (((Number(data[0][key]) || 0) - lo) / span) * h;
            return [{ x: pad.left, y }, { x: pad.left + w, y }];
        }
        return data.map((d, i) => ({
            x: pad.left + (i / (n - 1)) * w,
            y: pad.top + h - (((Number(d[key]) || 0) - lo) / span) * h,
        }));
    }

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
            ctx.bezierCurveTo(
                p1.x + (p2.x - p0.x) / 6,
                p1.y + (p2.y - p0.y) / 6,
                p2.x - (p3.x - p1.x) / 6,
                p2.y - (p3.y - p1.y) / 6,
                p2.x, p2.y
            );
        }
    }

    function drawSpark(canvas, data) {
        if (!canvas || !data || !data.length) return;
        const dpr = window.devicePixelRatio || 1;
        const rect = canvas.getBoundingClientRect();
        const W = Math.max(rect.width, 80);
        const H = Math.max(rect.height, 28);
        canvas.width = W * dpr;
        canvas.height = H * dpr;
        const ctx = canvas.getContext('2d');
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        const pad = { top: 3, right: 2, bottom: 3, left: 2 };
        const w = W - pad.left - pad.right;
        const h = H - pad.top - pad.bottom;

        ctx.strokeStyle = grid;
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(pad.left, pad.top + h * 0.5);
        ctx.lineTo(pad.left + w, pad.top + h * 0.5);
        ctx.stroke();

        function drawSeries(key, stroke, fill) {
            const pts = toPoints(data, key, w, h, pad);
            if (!pts.length) return;
            const bottom = pad.top + h;
            ctx.beginPath();
            smoothPath(ctx, pts);
            ctx.lineTo(pts[pts.length - 1].x, bottom);
            ctx.lineTo(pts[0].x, bottom);
            ctx.closePath();
            ctx.fillStyle = fill;
            ctx.fill();
            ctx.beginPath();
            smoothPath(ctx, pts);
            ctx.strokeStyle = stroke;
            ctx.lineWidth = 1.5;
            ctx.lineJoin = 'round';
            ctx.lineCap = 'round';
            ctx.stroke();
        }

        drawSeries('disk', '#f59e0b', 'rgba(245,158,11,0.08)');
        drawSeries('ram', '#38bdf8', 'rgba(56,189,248,0.10)');
        drawSeries('cpu', '#22c55e', 'rgba(34,197,94,0.12)');
    }

    function drawAll() {
        document.querySelectorAll('canvas.monitoring-spark').forEach((canvas) => {
            const id = canvas.getAttribute('data-server-id');
            drawSpark(canvas, sparks[id] || []);
        });
    }

    drawAll();
    window.addEventListener('resize', drawAll);
})();
</script>
@endif

@if($canAlerts && $canManage && $servers->isNotEmpty())
{{-- Quick setup modal — stays on Monitoring --}}
<div id="setup-modal" class="hidden fixed inset-0 z-50" role="dialog" aria-modal="true" aria-labelledby="setup-modal-title">
    <div class="absolute inset-0 bg-slate-950/70" data-setup-close></div>
    <div class="relative mx-auto flex min-h-full items-end sm:items-center justify-center p-4 sm:p-6">
        <div class="w-full max-w-lg rounded-xl border border-slate-800 bg-slate-900 shadow-2xl">
            <div class="flex items-start justify-between gap-3 border-b border-slate-800 px-5 py-4">
                <div class="min-w-0">
                    <h2 id="setup-modal-title" class="text-sm font-semibold text-slate-100 truncate">Setup</h2>
                    <p id="setup-modal-sub" class="mt-0.5 text-[11px] text-slate-500 font-mono truncate"></p>
                </div>
                <button type="button" data-setup-close
                        class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-800 hover:text-slate-200 transition-colors"
                        aria-label="Close">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="px-5 py-4 space-y-3 max-h-[min(70vh,28rem)] overflow-y-auto">
                <p id="setup-modal-status" class="text-xs text-slate-500">Scanning…</p>
                <div id="setup-modal-discovered" class="hidden text-[11px] text-slate-500"></div>
                <div id="setup-modal-list" class="space-y-0"></div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-800 px-5 py-3">
                <a id="setup-modal-server-link" href="#" class="text-[11px] text-slate-500 hover:text-slate-300 transition-colors">
                    Open server
                </a>
                <div class="flex items-center gap-2">
                    <button type="button" data-setup-close class="btn-secondary-sm">Cancel</button>
                    <button type="button" id="setup-modal-apply" class="btn-primary-sm" disabled>Apply</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const modal = document.getElementById('setup-modal');
    const titleEl = document.getElementById('setup-modal-title');
    const subEl = document.getElementById('setup-modal-sub');
    const statusEl = document.getElementById('setup-modal-status');
    const discEl = document.getElementById('setup-modal-discovered');
    const listEl = document.getElementById('setup-modal-list');
    const applyBtn = document.getElementById('setup-modal-apply');
    const serverLink = document.getElementById('setup-modal-server-link');

    let suggestionsUrl = '';
    let applyUrl = '';
    let suggestions = [];

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function closeModal() {
        modal?.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
        suggestions = [];
        suggestionsUrl = '';
        applyUrl = '';
    }

    function openModal(btn) {
        suggestionsUrl = btn.dataset.suggestionsUrl || '';
        applyUrl = btn.dataset.applyUrl || '';
        if (titleEl) titleEl.textContent = btn.dataset.serverName || 'Setup';
        if (subEl) subEl.textContent = btn.dataset.serverHost || '';
        if (serverLink) serverLink.href = btn.dataset.serverHref || '#';
        if (listEl) listEl.innerHTML = '';
        if (discEl) {
            discEl.textContent = '';
            discEl.classList.add('hidden');
        }
        if (statusEl) statusEl.textContent = 'Scanning…';
        if (applyBtn) {
            applyBtn.disabled = true;
            applyBtn.textContent = 'Apply';
        }
        modal?.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
        scan();
    }

    function render(data) {
        suggestions = Array.isArray(data.suggestions) ? data.suggestions : [];
        if (discEl) {
            const d = data.discovered || {};
            const bits = [];
            if (d.docker?.installed) bits.push('Docker ' + (d.docker.items || []).length);
            else bits.push('No Docker');
            if (d.pm2?.installed) bits.push('PM2 ' + (d.pm2.items || []).length);
            else bits.push('No PM2');
            if (data.status?.has_metrics) bits.push('Metrics OK');
            if ((data.status?.uptime_checks || 0) > 0) bits.push('Uptime ' + data.status.uptime_checks);
            discEl.textContent = bits.join(' · ');
            discEl.classList.remove('hidden');
        }

        if (!listEl) return;
        listEl.innerHTML = '';
        if (!suggestions.length) {
            listEl.innerHTML = '<p class="text-xs text-slate-500 py-2">Nothing to suggest. Add a project health URL, or use Pro for Docker/PM2.</p>';
            if (applyBtn) applyBtn.disabled = true;
            return;
        }

        let hasActionable = false;
        for (const s of suggestions) {
            const done = !!s.already_configured;
            const needsUrl = !!s.needs_url;
            const row = document.createElement(done ? 'div' : 'label');
            row.className = 'flex items-start gap-3 border-b border-slate-800/80 py-2.5 last:border-0' + (done ? '' : ' cursor-pointer');
            const checked = !done && !!s.recommended && !needsUrl;
            if (!done) hasActionable = true;

            if (done) {
                row.innerHTML = `
                    <span class="mt-0.5 inline-flex h-3.5 w-3.5 shrink-0 items-center justify-center rounded border border-emerald-700/60 bg-emerald-950/40 text-[9px] text-emerald-400" aria-hidden="true">✓</span>
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-center gap-2">
                            <span class="text-sm text-slate-200">${escapeHtml(s.title || s.id)}</span>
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
                            <select class="setup-modal-url-pick mt-1.5 w-full rounded border border-slate-700 bg-slate-950 px-2 py-1 text-[11px] text-slate-200"
                                    data-id="${escapeHtml(s.id)}">
                                <option value="">Choose existing URL…</option>
                                ${urlOptions.map((o) =>
                                    '<option value="' + escapeHtml(o.value) + '" data-name="' + escapeHtml(o.name || '') + '">' +
                                    escapeHtml(o.label || o.value) + '</option>'
                                ).join('')}
                                <option value="__custom__">Custom URL…</option>
                            </select>
                            <input type="url" class="setup-modal-url mt-1.5 w-full rounded border border-slate-700 bg-slate-950 px-2 py-1 text-[11px] text-slate-200 placeholder:text-slate-600 hidden"
                                   data-id="${escapeHtml(s.id)}" placeholder="https://example.com/health" autocomplete="off">
                        `;
                    } else {
                        extras += `
                            <input type="url" class="setup-modal-url mt-1.5 w-full rounded border border-slate-700 bg-slate-950 px-2 py-1 text-[11px] text-slate-200 placeholder:text-slate-600"
                                   data-id="${escapeHtml(s.id)}" placeholder="https://example.com/health" autocomplete="off">
                        `;
                    }
                }
                if (statusPages.length) {
                    extras += `
                        <select class="setup-modal-status-page mt-1.5 w-full rounded border border-slate-700 bg-slate-950 px-2 py-1 text-[11px] text-slate-200"
                                data-id="${escapeHtml(s.id)}">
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
                    <input type="checkbox" class="setup-modal-check mt-0.5 h-3.5 w-3.5 rounded border-slate-600 bg-slate-950 text-sky-500"
                           data-id="${escapeHtml(s.id)}" data-needs-url="${needsUrl ? '1' : '0'}" ${checked ? 'checked' : ''}>
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-center gap-2">
                            <span class="text-sm text-slate-200">${escapeHtml(s.title || s.id)}</span>
                            ${s.group ? '<span class="text-[10px] text-slate-600">' + escapeHtml(s.group) + '</span>' : ''}
                        </span>
                        <span class="block text-[11px] text-slate-500 mt-0.5">${escapeHtml(s.description || '')}</span>
                        ${extras}
                    </span>
                `;
            }
            listEl.appendChild(row);
        }
        if (!hasActionable && applyBtn) applyBtn.disabled = true;
        listEl.querySelectorAll('.setup-modal-check').forEach((el) => {
            el.addEventListener('change', syncApplyEnabled);
        });
        listEl.querySelectorAll('.setup-modal-url-pick').forEach((el) => {
            el.addEventListener('change', () => {
                const id = el.getAttribute('data-id');
                const urlEl = listEl.querySelector('.setup-modal-url[data-id="' + CSS.escape(id) + '"]');
                const check = listEl.querySelector('.setup-modal-check[data-id="' + CSS.escape(id) + '"]');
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
                syncApplyEnabled();
            });
        });
        listEl.querySelectorAll('.setup-modal-url').forEach((el) => {
            el.addEventListener('input', syncApplyEnabled);
            el.addEventListener('focus', () => {
                const id = el.getAttribute('data-id');
                const check = listEl.querySelector('.setup-modal-check[data-id="' + CSS.escape(id) + '"]');
                if (check && !check.checked) {
                    check.checked = true;
                    syncApplyEnabled();
                }
            });
        });
        listEl.querySelectorAll('.setup-modal-status-page').forEach((el) => {
            el.addEventListener('change', () => {
                const id = el.getAttribute('data-id');
                const check = listEl.querySelector('.setup-modal-check[data-id="' + CSS.escape(id) + '"]');
                if (check && !check.checked && el.value) {
                    check.checked = true;
                    syncApplyEnabled();
                }
            });
        });
        syncApplyEnabled();
    }

    function selectedUrlFor(id) {
        const pick = listEl?.querySelector('.setup-modal-url-pick[data-id="' + CSS.escape(id) + '"]');
        if (pick && pick.value && pick.value !== '__custom__') {
            return {
                url: pick.value.trim(),
                name: pick.selectedOptions?.[0]?.getAttribute('data-name') || '',
            };
        }
        const urlEl = listEl?.querySelector('.setup-modal-url[data-id="' + CSS.escape(id) + '"]');
        return { url: (urlEl?.value || '').trim(), name: '' };
    }

    function syncApplyEnabled() {
        if (!applyBtn) return;
        const checks = [...(listEl?.querySelectorAll('.setup-modal-check:checked') || [])];
        let ok = checks.length > 0;
        for (const el of checks) {
            if (el.getAttribute('data-needs-url') !== '1') continue;
            const id = el.getAttribute('data-id');
            const { url } = selectedUrlFor(id);
            if (!url || !/^https?:\/\//i.test(url)) {
                ok = false;
                break;
            }
        }
        applyBtn.disabled = !ok;
    }

    async function scan() {
        if (!suggestionsUrl) return;
        try {
            const res = await fetch(suggestionsUrl, { headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (!res.ok || !data.ok) throw new Error(data.message || 'Scan failed');
            if (statusEl) {
                const d = data.discovered || {};
                const dockerN = (d.docker?.items || []).length;
                const pm2N = (d.pm2?.items || []).length;
                const bits = [];
                if (d.docker?.installed) bits.push(dockerN + ' container' + (dockerN === 1 ? '' : 's'));
                if (d.pm2?.installed) bits.push(pm2N + ' PM2 app' + (pm2N === 1 ? '' : 's'));
                statusEl.textContent = bits.length
                    ? ('Found ' + bits.join(', ') + '. Tick what to watch, then Apply.')
                    : 'Tick suggestions below, then Apply.';
            }
            render(data);
        } catch (e) {
            if (statusEl) statusEl.textContent = e.message || 'Scan failed';
            if (applyBtn) applyBtn.disabled = true;
        }
    }

    async function applySelected() {
        const checks = [...(listEl?.querySelectorAll('.setup-modal-check:checked') || [])];
        const ids = [];
        const payloads = {};
        for (const el of checks) {
            const id = el.getAttribute('data-id');
            if (!id) continue;
            const payload = {};
            if (el.getAttribute('data-needs-url') === '1') {
                const picked = selectedUrlFor(id);
                if (!picked.url || !/^https?:\/\//i.test(picked.url)) {
                    if (statusEl) statusEl.textContent = 'Choose an existing URL or enter a public https URL.';
                    return;
                }
                payload.url = picked.url;
                if (picked.name) payload.name = picked.name;
            }
            const pageEl = listEl?.querySelector('.setup-modal-status-page[data-id="' + CSS.escape(id) + '"]');
            const pageId = parseInt(pageEl?.value || '', 10);
            if (pageId > 0) payload.status_page_id = pageId;
            if (Object.keys(payload).length) payloads[id] = payload;
            ids.push(id);
        }
        if (!ids.length || !applyUrl) return;
        if (statusEl) statusEl.textContent = 'Applying…';
        if (applyBtn) {
            applyBtn.disabled = true;
            applyBtn.textContent = 'Applying…';
        }
        try {
            const res = await fetch(applyUrl, {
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
            if (statusEl) statusEl.textContent = `Applied ${applied}. Skipped ${skipped}.`;
            if (typeof window.showToast === 'function') {
                window.showToast(`Applied ${applied} watch${applied === 1 ? '' : 'es'}.`, 'success');
            }
            // Refresh list in-place, then soft-reload table counts
            await scan();
            setTimeout(() => window.location.reload(), 600);
        } catch (e) {
            if (statusEl) statusEl.textContent = e.message || 'Apply failed';
            if (applyBtn) {
                applyBtn.textContent = 'Apply';
                syncApplyEnabled();
            }
        }
    }

    document.querySelectorAll('[data-setup-open]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            openModal(btn);
        });
    });

    document.querySelectorAll('[data-setup-close]').forEach((el) => {
        el.addEventListener('click', closeModal);
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) closeModal();
    });

    applyBtn?.addEventListener('click', applySelected);

    // Bulk selection helpers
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
