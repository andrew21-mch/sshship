@extends('layouts.app')

@section('title', 'Uptime – '.$check->name)

@section('content')
<div class="max-w-6xl space-y-6">
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div>
            <h1 class="text-2xl font-semibold text-slate-100">{{ $check->name }}</h1>
            <p class="mt-1 text-sm text-slate-400 font-mono">
                @if($check->type === 'http')
                    {{ $check->url }}
                @else
                    {{ $check->host }}:{{ $check->port }}
                @endif
            </p>
        </div>
        <a href="{{ route('uptime.index') }}" class="text-sm text-slate-400 hover:text-slate-200">← Back</a>
    </div>

    @if($check->openIncident)
        <div class="rounded-xl border border-red-500/20 bg-red-500/10 px-4 py-3 text-sm text-red-200">
            <span class="font-semibold">Incident open</span>
            <span class="text-red-300/80">since {{ $check->openIncident->started_at->diffForHumans() }}</span>
        </div>
    @endif

    <div class="grid lg:grid-cols-3 gap-4">
        <div class="lg:col-span-2 rounded-xl border border-slate-800 bg-slate-900/60 p-5">
            <p class="text-xs font-medium text-slate-400 mb-4">Recent checks</p>

            <div class="mb-4">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-[11px] text-slate-500">Last 24h</p>
                    <p class="text-[11px] text-slate-600 font-mono">
                        {{ \Illuminate\Support\Carbon::parse($history24h['since'] ?? now()->subDay())->diffForHumans() }} → now
                    </p>
                </div>
                <div class="mt-2 flex gap-[2px] overflow-hidden rounded-md border border-slate-800 bg-slate-950/40 p-2">
                    @foreach(($history24h['buckets'] ?? []) as $b)
                        <span class="h-3 w-[6px] rounded-[2px]
                            {{ $b === 'down' ? 'bg-red-500/70' : ($b === 'up' ? 'bg-emerald-500/70' : 'bg-slate-700') }}"
                            title="{{ $b }}"></span>
                    @endforeach
                </div>
                <div class="mt-2 flex items-center gap-3 text-[11px] text-slate-500">
                    <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-sm bg-emerald-500/70"></span> up</span>
                    <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-sm bg-red-500/70"></span> down</span>
                    <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-sm bg-slate-700"></span> unknown</span>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="text-left text-slate-500">
                        <tr>
                            <th class="py-2 pr-4 font-medium">Time</th>
                            <th class="py-2 pr-4 font-medium">Status</th>
                            <th class="py-2 pr-4 font-medium">Latency</th>
                            <th class="py-2 pr-4 font-medium">HTTP</th>
                            <th class="py-2 pr-4 font-medium">Error</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70">
                        @foreach($results as $r)
                            <tr>
                                <td class="py-2 pr-4 text-slate-400 text-xs font-mono">{{ $r->checked_at?->format('Y-m-d H:i:s') }}</td>
                                <td class="py-2 pr-4">
                                    @if($r->status === 'up')
                                        <span class="text-emerald-300 font-semibold">up</span>
                                    @else
                                        <span class="text-red-300 font-semibold">down</span>
                                    @endif
                                </td>
                                <td class="py-2 pr-4 text-slate-300 text-xs font-mono">{{ $r->latency_ms ? ($r->latency_ms.'ms') : '—' }}</td>
                                <td class="py-2 pr-4 text-slate-300 text-xs font-mono">{{ $r->http_status ?? '—' }}</td>
                                <td class="py-2 pr-4 text-slate-500 text-xs">{{ \Illuminate\Support\Str::limit($r->error_message ?? '', 80) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $results->links() }}
            </div>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
            <p class="text-xs font-medium text-slate-400 mb-4">Incidents</p>
            <div class="space-y-3">
                @forelse($incidents as $i)
                    <div class="rounded-lg border border-slate-800 bg-slate-950/40 p-3">
                        <p class="text-xs font-semibold text-slate-200">
                            {{ $i->status === 'open' ? 'Open' : 'Resolved' }}
                            <span class="text-slate-500 font-normal">· {{ $i->started_at->toDayDateTimeString() }}</span>
                        </p>
                        @if($i->resolved_at)
                            <p class="mt-1 text-[11px] text-slate-500">
                                Duration: {{ $i->started_at->diffForHumans($i->resolved_at, true) }}
                            </p>
                        @endif
                        @if($i->last_error_message)
                            <p class="mt-2 text-[11px] text-red-200/80">{{ \Illuminate\Support\Str::limit($i->last_error_message, 120) }}</p>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-slate-500">No incidents yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection

