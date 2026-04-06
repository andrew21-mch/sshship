{{--
  Traffic flow preview for load balancing.
  Interactive: pass $servers (collection), $entryServerId (int|null), $backendPort (int), $sticky (bool), $interactive true.
  Static (project show): pass $interactive false, $balancerServer, $backendServers (collection of Server), $backendPort, $sticky.
--}}
@php
    $interactive = $interactive ?? true;
    $backendPort = (int) ($backendPort ?? 80);
    $sticky = (bool) ($sticky ?? false);
    if (! $interactive && isset($balancerServer, $backendServers)) {
        $balLabel = $balancerServer->name;
        $balHost = $balancerServer->host;
    } elseif ($interactive && isset($servers)) {
        $eid = (int) ($entryServerId ?? 0);
        $bal = $eid > 0 ? $servers->firstWhere('id', $eid) : null;
        $bal ??= $servers->first();
        $balLabel = $bal?->name ?? '—';
        $balHost = $bal?->host ?? '—';
        $backendServers = $bal
            ? $servers->filter(fn ($s) => (int) $s->id !== (int) $bal->id)->values()
            : collect();
    } else {
        $balLabel = '—';
        $balHost = '—';
        $backendServers = collect();
    }
@endphp
<div class="rounded-lg border border-slate-700/80 bg-slate-950/80 p-4 {{ $interactive ? '' : 'mt-2' }}"
     id="{{ $interactive ? 'load-balance-diagram' : 'load-balance-diagram-static' }}"
     @if($interactive) data-lb-diagram="1" @endif
     role="img"
     aria-label="Diagram: visitors connect to the load balancer VPS, which proxies traffic to backend VPSes">
    <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 mb-3">Traffic flow</p>

    <div class="flex flex-col items-center gap-0 text-[11px] text-slate-300 max-w-md mx-auto">
        {{-- Visitors --}}
        <div class="rounded-lg border border-slate-600 bg-slate-900/90 px-4 py-2.5 text-center w-full max-w-[220px]">
            <span class="font-medium text-slate-200">Visitors</span>
            <span class="block text-[10px] text-slate-500 mt-0.5">Browsers &amp; APIs</span>
        </div>

        <div class="flex flex-col items-center py-1 text-slate-500" aria-hidden="true">
            <svg class="w-4 h-6 text-slate-600" fill="none" viewBox="0 0 24 40" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v28M8 32l4 4 4-4"/></svg>
            <span class="text-[9px] uppercase tracking-wide">DNS → your domain</span>
        </div>

        {{-- Balancer --}}
        <div class="rounded-lg border border-sky-500/40 bg-sky-500/10 px-4 py-2.5 text-center w-full max-w-[280px]">
            <span class="text-[10px] font-semibold uppercase tracking-wide text-sky-300/90">Load balancer (public)</span>
            @if ($interactive)
                <p class="mt-1 font-mono text-xs text-sky-200/95 break-all"><span id="lb-diagram-balancer-label">{{ $balLabel }}</span></p>
                <p class="text-[10px] text-sky-400/80 mt-0.5"><span id="lb-diagram-balancer-host">{{ $balHost }}</span> · NGINX :80</p>
            @else
                <p class="mt-1 font-mono text-xs text-sky-200/95 break-all">{{ $balLabel }}</p>
                <p class="text-[10px] text-sky-400/80 mt-0.5">{{ $balHost }} · NGINX :80</p>
            @endif
        </div>

        <div class="flex flex-col items-center py-1 text-slate-500" aria-hidden="true">
            <svg class="w-4 h-6 text-slate-600" fill="none" viewBox="0 0 24 40" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v28M8 32l4 4 4-4"/></svg>
            <span class="text-[9px] uppercase tracking-wide text-center px-2">
                <span id="lb-diagram-upstream-label">{{ $sticky ? 'ip_hash (sticky)' : 'Round-robin upstream' }}</span>
            </span>
        </div>

        {{-- Backends row --}}
        @if ($interactive)
            <div id="lb-diagram-backends" class="flex flex-wrap justify-center gap-3 w-full">
                @foreach ($backendServers as $bs)
                    <div class="lb-diagram-backend rounded-lg border border-emerald-500/35 bg-emerald-500/10 px-3 py-2 text-center min-w-[120px] max-w-[200px] flex-1" data-server-id="{{ $bs->id }}">
                        <span class="text-[10px] font-semibold uppercase tracking-wide text-emerald-300/90">Backend</span>
                        <p class="mt-1 font-mono text-[11px] text-emerald-200/95 break-all lb-be-name">{{ $bs->name }}</p>
                        <p class="text-[10px] text-emerald-400/80 mt-0.5"><span class="lb-be-host">{{ $bs->host }}</span> · <span class="lb-be-port">{{ $backendPort }}</span></p>
                    </div>
                @endforeach
            </div>
        @else
            <div class="flex flex-wrap justify-center gap-3 w-full">
                @forelse ($backendServers as $bs)
                    <div class="rounded-lg border border-emerald-500/35 bg-emerald-500/10 px-3 py-2 text-center min-w-[120px] max-w-[200px] flex-1">
                        <span class="text-[10px] font-semibold uppercase tracking-wide text-emerald-300/90">Backend</span>
                        <p class="mt-1 font-mono text-[11px] text-emerald-200/95 break-all">{{ $bs->name }}</p>
                        <p class="text-[10px] text-emerald-400/80 mt-0.5">{{ $bs->host }} · {{ $backendPort }}</p>
                    </div>
                @empty
                    <p class="text-[11px] text-slate-500">No backends (add another VPS)</p>
                @endforelse
            </div>
        @endif

        @if ($interactive)
            <p class="text-[10px] text-slate-600 mt-3 text-center leading-relaxed">Deploy updates <span class="text-slate-500">all</span> servers; only the balancer terminates TLS and serves your domain on port 80.</p>
        @endif
    </div>
</div>

@if ($interactive && isset($servers))
<script type="application/json" id="lb-diagram-servers-json">@json($servers->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'host' => $s->host])->values())</script>
@endif
