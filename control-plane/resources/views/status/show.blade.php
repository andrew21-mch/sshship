@extends('layouts.marketing')
@section('title', $page->name)

@section('content')
<div class="pt-20 pb-16">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 space-y-8">
        <div class="rounded-2xl border border-slate-800 bg-slate-900/50 p-6">
            @if(!empty($loadWarning))
                <div class="mb-4 rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-100">
                    {{ $loadWarning }}
                </div>
            @endif
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold text-slate-50">{{ $page->name }}</h1>
                    @if($page->description)
                        <p class="mt-2 text-sm text-slate-400 max-w-prose">{{ $page->description }}</p>
                    @endif
                </div>
                <div class="text-right">
                    <span class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold
                        {{ $overallDown ? 'bg-red-500/10 text-red-200 border border-red-500/20' : 'bg-emerald-500/10 text-emerald-200 border border-emerald-500/20' }}">
                        <span class="h-2 w-2 rounded-full {{ $overallDown ? 'bg-red-400' : 'bg-emerald-400' }}"></span>
                        {{ $overallDown ? 'Degraded' : 'All systems operational' }}
                    </span>
                    <p class="text-[11px] text-slate-500 mt-2">Updated {{ now()->diffForHumans() }}</p>
                </div>
            </div>
        </div>

        {{-- SLO --}}
        <div class="grid sm:grid-cols-3 gap-4">
            @foreach($slo as $row)
                <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
                    <p class="text-[11px] uppercase tracking-wider text-slate-500">{{ $row['days'] }} days</p>
                    <p class="mt-1 text-2xl font-bold text-slate-50">
                        {{ $row['uptime_percent'] !== null ? rtrim(rtrim(number_format($row['uptime_percent'], 3), '0'), '.') : 'n/a' }}%
                    </p>
                    <p class="mt-2 text-xs text-slate-500">
                        {{ number_format($row['incident_count']) }} incidents
                        @if($row['mttr_minutes'] !== null)
                            · MTTR {{ $row['mttr_minutes'] }}m
                        @endif
                    </p>
                </div>
            @endforeach
        </div>

        <div class="flex items-center justify-end">
            <a href="{{ route('status.export', $page->slug).($page->is_public ? '' : '?token='.$page->access_token) }}"
               class="text-xs text-slate-400 hover:text-slate-200 underline underline-offset-2">
                Export SLO CSV
            </a>
        </div>

        {{-- Checks --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <div class="border-b border-slate-800 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-200">Services</h2>
            </div>
            <div class="divide-y divide-slate-800/40">
                @foreach($checks as $c)
                    <div class="px-6 py-4 flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-slate-200 truncate">{{ $c->name }}</p>
                            <p class="text-xs text-slate-500 truncate mt-1">
                                {{ strtoupper((string) ($c->type ?? 'unknown')) }}
                                @if(($c->type ?? '') === \App\Models\UptimeCheck::TYPE_HTTP)
                                    · {{ $c->url ?: 'n/a' }}
                                @else
                                    · {{ $c->host ?: 'n/a' }}:{{ $c->port ?? '—' }}
                                @endif
                            </p>
                            @php
                                $row = collect($history24h ?? [])->firstWhere('check_id', $c->id);
                                $buckets = is_array($row) ? ($row['buckets'] ?? []) : [];
                            @endphp
                            @if(!empty($buckets))
                                <div class="mt-3 flex items-center gap-0.5" title="Last 24h (30m buckets)">
                                    @foreach($buckets as $b)
                                        <span class="h-2 w-2 rounded-sm
                                            {{ $b === 'down' ? 'bg-red-400/90' : ($b === 'up' ? 'bg-emerald-400/80' : 'bg-slate-700') }}">
                                        </span>
                                    @endforeach
                                </div>
                                <p class="mt-1 text-[10px] text-slate-600">24h history</p>
                            @endif
                        </div>
                        @php
                            $latest = ($latestByCheckId ?? collect())->get((int) $c->id);
                            $isDown = $c->openIncident !== null || (($latest['status'] ?? null) === 'down');
                            $isUnknown = ! $latest;
                            $lastCheckedLabel = $latest['checked_at_label'] ?? null;
                        @endphp
                        <span class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold
                            {{ $isUnknown ? 'bg-slate-800 text-slate-300 border border-slate-700' : ($isDown ? 'bg-red-500/10 text-red-200 border border-red-500/20' : 'bg-emerald-500/10 text-emerald-200 border border-emerald-500/20') }}">
                            <span class="h-2 w-2 rounded-full {{ $isUnknown ? 'bg-slate-500' : ($isDown ? 'bg-red-400' : 'bg-emerald-400') }}"></span>
                            {{ $isUnknown ? 'Unknown' : ($isDown ? 'Down' : 'Up') }}
                        </span>
                        @if($lastCheckedLabel)
                            <span class="ml-2 text-[10px] text-slate-600">{{ $lastCheckedLabel }}</span>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Incidents --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <div class="border-b border-slate-800 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-200">Recent incidents</h2>
            </div>
            @if($recentIncidents->isEmpty())
                <div class="px-6 py-10 text-center text-sm text-slate-500">No incidents in this period.</div>
            @else
                <div class="divide-y divide-slate-800/40">
                    @foreach($recentIncidents as $inc)
                        <div class="px-6 py-4">
                            <div class="flex items-center justify-between gap-4">
                                <p class="text-sm font-medium text-slate-200">
                                    {{ $inc['check_name'] ?? 'Service' }}
                                    <span class="text-xs text-slate-500 font-normal ml-2">{{ $inc['started_at_label'] ?? 'Unknown start time' }}</span>
                                </p>
                                <span class="text-xs font-semibold {{ ($inc['status'] ?? null) === 'open' ? 'text-red-300' : 'text-emerald-300' }}">
                                    {{ ($inc['status'] ?? null) === 'open' ? 'OPEN' : 'RESOLVED' }}
                                </span>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">
                                @if(($inc['last_http_status'] ?? null) !== null)
                                    HTTP {{ $inc['last_http_status'] }} ·
                                @endif
                                @if(($inc['last_latency_ms'] ?? null) !== null)
                                    {{ $inc['last_latency_ms'] }}ms ·
                                @endif
                                {{ $inc['last_error_message'] ?? 'No additional details.' }}
                            </p>
                            @if($inc['duration_label'] ?? null)
                                <p class="mt-1 text-[11px] text-slate-600">
                                    Duration: {{ $inc['duration_label'] }}
                                </p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

