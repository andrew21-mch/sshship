@extends('layouts.marketing')
@section('title', $page->name)
@section('description', $page->description ?: ($page->name.' — live status'))

@section('content')
<div class="relative pt-16 pb-20 overflow-hidden">
    @include('partials.marketing-hero-backdrop', ['heroIntensity' => 'soft'])

    <div class="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 space-y-8">
        <div class="panel p-6 sm:p-8">
            @if(!empty($loadWarning))
                <div class="mb-4 rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-100">
                    {{ $loadWarning }}
                </div>
            @endif
            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
                <div>
                    <p class="text-[11px] uppercase tracking-wider text-slate-500 mb-2">Status</p>
                    <h1 class="font-display text-3xl sm:text-4xl font-bold text-slate-50 tracking-tight">{{ $page->name }}</h1>
                    @if($page->description)
                        <p class="mt-3 text-sm text-slate-400 max-w-prose leading-relaxed">{{ $page->description }}</p>
                    @endif
                </div>
                <div class="sm:text-right shrink-0">
                    <span class="inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-xs font-semibold
                        {{ $overallDown ? 'bg-red-500/10 text-red-200 border border-red-500/20' : 'bg-emerald-500/10 text-emerald-200 border border-emerald-500/20' }}">
                        <span class="h-2 w-2 rounded-full {{ $overallDown ? 'bg-red-400 animate-pulse' : 'bg-emerald-400' }}"></span>
                        {{ $overallDown ? 'Some systems down' : 'All systems operational' }}
                    </span>
                    <p class="text-[11px] text-slate-500 mt-2">Updated {{ now()->diffForHumans() }}</p>
                </div>
            </div>
        </div>

        <div class="grid sm:grid-cols-3 gap-4">
            @foreach($slo as $row)
                <div class="panel p-5">
                    <p class="text-[11px] uppercase tracking-wider text-slate-500">{{ $row['days'] }} days</p>
                    <p class="mt-1 text-2xl font-bold text-slate-50 font-display">
                        {{ $row['uptime_percent'] !== null ? rtrim(rtrim(number_format($row['uptime_percent'], 3), '0'), '.') : 'n/a' }}%
                    </p>
                    <p class="mt-2 text-xs text-slate-500">
                        {{ number_format($row['incident_count']) }} {{ $row['incident_count'] === 1 ? 'incident' : 'incidents' }}
                        @if($row['mttr_minutes'] !== null)
                            · avg recovery {{ $row['mttr_minutes'] }}m
                        @endif
                    </p>
                </div>
            @endforeach
        </div>

        <div class="flex items-center justify-end">
            <a href="{{ route('status.export', $page->slug).($page->is_public ? '' : '?token='.$page->access_token) }}"
               class="text-xs text-slate-400 hover:text-sky-300 transition-colors">
                Export SLO CSV
            </a>
        </div>

        <div class="panel overflow-hidden">
            <div class="border-b border-slate-800 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-200">Services</h2>
            </div>
            <div class="divide-y divide-slate-800/40">
                @forelse($checks as $c)
                    <div class="px-6 py-4 flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                        <div class="min-w-0 flex-1">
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
                                <div class="mt-3 flex items-center gap-0.5" title="Last 24 hours">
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
                        <div class="flex items-center gap-2 shrink-0">
                            <span class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold
                                {{ $isUnknown ? 'bg-slate-800 text-slate-300 border border-slate-700' : ($isDown ? 'bg-red-500/10 text-red-200 border border-red-500/20' : 'bg-emerald-500/10 text-emerald-200 border border-emerald-500/20') }}">
                                <span class="h-2 w-2 rounded-full {{ $isUnknown ? 'bg-slate-500' : ($isDown ? 'bg-red-400' : 'bg-emerald-400') }}"></span>
                                {{ $isUnknown ? 'Unknown' : ($isDown ? 'Down' : 'Up') }}
                            </span>
                            @if($lastCheckedLabel)
                                <span class="text-[10px] text-slate-600">{{ $lastCheckedLabel }}</span>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="px-6 py-10 text-center text-sm text-slate-500">No services on this page yet.</div>
                @endforelse
            </div>
        </div>

        <div class="panel overflow-hidden">
            <div class="border-b border-slate-800 px-6 py-4">
                <h2 class="text-sm font-semibold text-slate-200">Recent incidents</h2>
            </div>
            @if($recentIncidents->isEmpty())
                <div class="px-6 py-10 text-center text-sm text-slate-500">No incidents in this period.</div>
            @else
                <div class="divide-y divide-slate-800/40">
                    @foreach($recentIncidents as $inc)
                        <div class="px-6 py-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-medium text-slate-200">
                                    {{ $inc['check_name'] ?? 'Service' }}
                                    <span class="text-xs text-slate-500 font-normal ml-2">{{ $inc['started_at_label'] ?? 'Unknown start time' }}</span>
                                </p>
                                <span class="text-xs font-semibold {{ ($inc['status'] ?? null) === 'open' ? 'text-red-300' : 'text-emerald-300' }}">
                                    {{ ($inc['status'] ?? null) === 'open' ? 'Open' : 'Resolved' }}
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
                                    Lasted {{ $inc['duration_label'] }}
                                </p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        @if(($manualIncidents ?? collect())->isNotEmpty())
            <div class="panel overflow-hidden">
                <div class="border-b border-slate-800 px-6 py-4">
                    <h2 class="text-sm font-semibold text-slate-200">Status updates</h2>
                </div>
                <div class="divide-y divide-slate-800/40">
                    @foreach($manualIncidents as $mi)
                        <div class="px-6 py-4 space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-medium text-slate-200">{{ $mi->title }}</p>
                                <span class="text-xs font-semibold text-sky-300">{{ ucfirst($mi->status) }} · {{ ucfirst($mi->impact) }}</span>
                            </div>
                            @foreach($mi->updates as $upd)
                                <p class="text-xs text-slate-400">
                                    <span class="text-slate-500">{{ $upd->created_at?->diffForHumans() }} — {{ ucfirst($upd->status) }}:</span>
                                    {{ $upd->body }}
                                </p>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if(($maintenances ?? collect())->isNotEmpty())
            <div class="panel overflow-hidden">
                <div class="border-b border-slate-800 px-6 py-4">
                    <h2 class="text-sm font-semibold text-slate-200">Maintenance</h2>
                </div>
                <div class="divide-y divide-slate-800/40">
                    @foreach($maintenances as $m)
                        <div class="px-6 py-4">
                            <p class="text-sm font-medium text-slate-200">{{ $m->title }}</p>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ $m->starts_at?->toDayDateTimeString() }} → {{ $m->ends_at?->toDayDateTimeString() }}
                                @if($m->isActiveAt())
                                    <span class="ml-2 text-amber-300">Active</span>
                                @endif
                            </p>
                            @if($m->body)
                                <p class="mt-2 text-xs text-slate-400">{{ $m->body }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="panel p-6 sm:p-8">
            <h2 class="text-sm font-semibold text-slate-200">Get incident updates</h2>
            <p class="mt-1 text-xs text-slate-500">Subscribe by email. Confirm via the link we send you.</p>
            @if(session('status'))
                <div class="mt-3 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-200">
                    {{ session('status') }}
                </div>
            @endif
            <form method="post" action="{{ route('status.subscribe', $page->slug).($page->is_public ? '' : '?token='.$page->access_token) }}" class="mt-4 flex flex-col sm:flex-row gap-3">
                @csrf
                <input type="email" name="email" required placeholder="you@company.com"
                       class="flex-1 rounded-lg border border-slate-700 bg-slate-950/60 px-3 py-2 text-sm text-slate-100 placeholder:text-slate-600 focus:border-sky-500 focus:outline-none" />
                <button type="submit" class="rounded-lg bg-sky-600 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-500">
                    Subscribe
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
