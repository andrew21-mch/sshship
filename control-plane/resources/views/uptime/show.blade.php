@extends('layouts.app')

@section('title', 'Uptime – '.$check->name)
@section('description', 'Results and incidents for this uptime check.')

@section('breadcrumb')
    <a href="{{ route('uptime.index') }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Uptime</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-400">{{ $check->name }}</span>
@endsection

@section('topbar-actions')
    <a href="{{ route('uptime.edit', $check) }}" class="btn-secondary-sm">Edit</a>
@endsection

@section('content')
<div class="w-full space-y-6">
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-semibold text-slate-50">{{ $check->name }}</h1>
                @if($check->openIncident)
                    <span class="inline-flex items-center rounded-full border border-red-500/20 bg-red-500/10 px-2 py-0.5 text-[11px] font-semibold text-red-200">Down</span>
                @elseif(!$check->enabled)
                    <span class="inline-flex items-center rounded-full border border-slate-700 bg-slate-800 px-2 py-0.5 text-[11px] font-semibold text-slate-400">Paused</span>
                @else
                    <span class="inline-flex items-center rounded-full border border-emerald-500/20 bg-emerald-500/10 px-2 py-0.5 text-[11px] font-semibold text-emerald-200">Up</span>
                @endif
            </div>
            <p class="mt-1 text-sm text-slate-400 font-mono break-all">
                @if($check->type === 'http')
                    {{ $check->url }}
                @else
                    {{ $check->host }}:{{ $check->port }}
                @endif
            </p>
        </div>
    </div>

    @if (session('status'))
        <div class="panel border-sky-500/25 bg-sky-500/5 px-4 py-3 text-sm text-sky-100">
            {{ session('status') }}
        </div>
    @endif

    @if($check->openIncident)
        <div class="panel border-red-500/25 bg-red-500/10 px-4 py-3 text-sm text-red-200">
            <span class="font-semibold">Incident open</span>
            <span class="text-red-300/80"> since {{ $check->openIncident->started_at->diffForHumans() }}</span>
        </div>
    @endif

    <div class="grid lg:grid-cols-3 gap-4">
        <div class="lg:col-span-2 panel p-5">
            <p class="text-xs font-medium text-slate-400 mb-4 uppercase tracking-wider">Recent checks</p>

            <div class="mb-4">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-[11px] text-slate-500">Last 24 hours</p>
                    <p class="text-[11px] text-slate-600 font-mono">
                        {{ \Illuminate\Support\Carbon::parse($history24h['since'] ?? now()->subDay())->diffForHumans() }} → now
                    </p>
                </div>
                <div class="mt-2 flex gap-[2px] overflow-hidden rounded-md border border-slate-800 bg-slate-950/40 p-2" title="30-minute buckets">
                    @foreach(($history24h['buckets'] ?? []) as $b)
                        <span class="h-3 w-[6px] rounded-[2px]
                            {{ $b === 'down' ? 'bg-red-500/70' : ($b === 'up' ? 'bg-emerald-500/70' : 'bg-slate-700') }}"
                            title="{{ $b === 'up' ? 'Up' : ($b === 'down' ? 'Down' : 'No data') }}"></span>
                    @endforeach
                </div>
                <div class="mt-2 flex items-center gap-3 text-[11px] text-slate-500">
                    <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-sm bg-emerald-500/70"></span> Up</span>
                    <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-sm bg-red-500/70"></span> Down</span>
                    <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-sm bg-slate-700"></span> No data</span>
                </div>
            </div>

            <div class="mb-6">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-[11px] text-slate-500">Latency (average when up)</p>
                    <p id="latencyRangeLabel" class="text-[11px] text-slate-600 font-mono"></p>
                </div>
                <div class="mt-2 rounded-md border border-slate-800 bg-slate-950/40 p-2">
                    <canvas id="latencyChart" class="w-full" height="90"></canvas>
                </div>
                <div class="mt-2 flex items-center gap-2 text-[11px] text-slate-500">
                    <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-sm bg-sky-400"></span> ms</span>
                    <span class="text-slate-600">(empty when no successful checks in that bucket)</span>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-slate-500">
                        <tr>
                            <th class="py-2 pr-4 font-medium text-xs uppercase tracking-wider">When</th>
                            <th class="py-2 pr-4 font-medium text-xs uppercase tracking-wider">Status</th>
                            <th class="py-2 pr-4 font-medium text-xs uppercase tracking-wider">Latency</th>
                            <th class="py-2 pr-4 font-medium text-xs uppercase tracking-wider">HTTP</th>
                            <th class="py-2 pr-4 font-medium text-xs uppercase tracking-wider">Error</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70">
                        @forelse($results as $r)
                            <tr class="hover:bg-slate-800/10">
                                <td class="py-2 pr-4 text-slate-400 text-xs font-mono">{{ $r->checked_at?->format('Y-m-d H:i:s') }}</td>
                                <td class="py-2 pr-4">
                                    @if($r->status === 'up')
                                        <span class="text-emerald-300 font-semibold text-xs">Up</span>
                                    @else
                                        <span class="text-red-300 font-semibold text-xs">Down</span>
                                    @endif
                                </td>
                                <td class="py-2 pr-4 text-slate-300 text-xs font-mono">{{ $r->latency_ms ? ($r->latency_ms.'ms') : '—' }}</td>
                                <td class="py-2 pr-4 text-slate-300 text-xs font-mono">{{ $r->http_status ?? '—' }}</td>
                                <td class="py-2 pr-4 text-slate-500 text-xs">{{ \Illuminate\Support\Str::limit($r->error_message ?? '', 80) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-8 text-center text-sm text-slate-500">No probe results yet. Checks appear after the first run.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($results->hasPages())
                <div class="mt-4">{{ $results->links() }}</div>
            @endif
        </div>

        <div class="panel p-5">
            <p class="text-xs font-medium text-slate-400 mb-4 uppercase tracking-wider">Incidents</p>
            <div class="space-y-3">
                @forelse($incidents as $i)
                    <div class="rounded-lg border border-slate-800 bg-slate-950/40 p-3">
                        <p class="text-xs font-semibold text-slate-200">
                            {{ $i->status === 'open' ? 'Open' : 'Resolved' }}
                            <span class="text-slate-500 font-normal">· {{ $i->started_at->toDayDateTimeString() }}</span>
                        </p>
                        @if($i->resolved_at)
                            <p class="mt-1 text-[11px] text-slate-500">
                                Lasted {{ $i->started_at->diffForHumans($i->resolved_at, true) }}
                            </p>
                        @endif
                        @if($i->last_error_message)
                            <p class="mt-2 text-[11px] text-red-200/80">{{ \Illuminate\Support\Str::limit($i->last_error_message, 120) }}</p>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-slate-500">No incidents yet. That’s a good sign.</p>
                @endforelse
            </div>
            <p class="mt-5 text-[11px] text-slate-600 leading-relaxed">
                Want a public view?
                <a href="{{ route('status-pages.create') }}" class="text-sky-400 hover:text-sky-300">Create a status page</a>
                and include this check.
            </p>
        </div>
    </div>
</div>

<script>
    (function () {
        const latency = {!! json_encode($latency24h ?? ['since' => now()->subDay()->toIso8601String(), 'bucket_minutes' => 30, 'buckets' => []]) !!};
        const canvas = document.getElementById('latencyChart');
        const label = document.getElementById('latencyRangeLabel');

        function draw() {
            if (!canvas) return;
            const ctx = canvas.getContext('2d');
            if (!ctx) return;

            const cssWidth = canvas.clientWidth || 600;
            const height = canvas.height || 90;
            const dpr = window.devicePixelRatio || 1;

            canvas.width = Math.floor(cssWidth * dpr);
            canvas.height = Math.floor(height * dpr);
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

            ctx.clearRect(0, 0, cssWidth, height);

            const buckets = Array.isArray(latency.buckets) ? latency.buckets : [];
            if (buckets.length === 0) {
                ctx.fillStyle = 'rgba(148,163,184,0.6)';
                ctx.font = '12px ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto';
                ctx.fillText('No latency data yet.', 8, 20);
                return;
            }

            const values = buckets.filter(v => typeof v === 'number' && isFinite(v));
            const min = values.length ? Math.min.apply(null, values) : 0;
            const max = values.length ? Math.max.apply(null, values) : 0;
            const span = Math.max(1, max - min);

            ctx.strokeStyle = 'rgba(51,65,85,0.65)';
            ctx.lineWidth = 1;
            for (let i = 1; i <= 2; i++) {
                const y = Math.round((height / 3) * i) + 0.5;
                ctx.beginPath();
                ctx.moveTo(0, y);
                ctx.lineTo(cssWidth, y);
                ctx.stroke();
            }

            const leftPad = 6;
            const rightPad = 6;
            const topPad = 8;
            const bottomPad = 10;
            const w = Math.max(1, cssWidth - leftPad - rightPad);
            const h = Math.max(1, height - topPad - bottomPad);

            ctx.strokeStyle = 'rgba(56,189,248,0.95)';
            ctx.lineWidth = 2;
            ctx.beginPath();

            let started = false;
            for (let i = 0; i < buckets.length; i++) {
                const v = buckets[i];
                if (typeof v !== 'number' || !isFinite(v)) {
                    started = false;
                    continue;
                }
                const x = leftPad + (i / Math.max(1, (buckets.length - 1))) * w;
                const t = (v - min) / span;
                const y = topPad + (1 - t) * h;

                if (!started) {
                    ctx.moveTo(x, y);
                    started = true;
                } else {
                    ctx.lineTo(x, y);
                }
            }
            ctx.stroke();

            if (label && latency.since) {
                try {
                    const since = new Date(latency.since);
                    label.textContent = since.toLocaleString() + ' → now';
                } catch (e) {}
            }

            ctx.fillStyle = 'rgba(148,163,184,0.7)';
            ctx.font = '11px ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto';
            if (values.length) {
                ctx.fillText(`${Math.round(min)}ms`, 8, height - 3);
                ctx.fillText(`${Math.round(max)}ms`, 8, 12);
            }
        }

        draw();
        window.addEventListener('resize', () => draw());
    })();
</script>
@endsection
