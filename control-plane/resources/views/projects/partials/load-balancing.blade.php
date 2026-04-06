{{-- Expects: $servers, $limits, $project (nullable for create). Gated by multi_server (Pro+); existing LB stays visible if plan lapses so users can turn it off. --}}
@php
    $showLbSection = $servers->count() > 1 && ($limits->can('multi_server') || ($project && $project->load_balance_enabled));
    $planBlocksLb = $project && $project->load_balance_enabled && $limits->cannot('multi_server');
    $lbOn = (bool) old('load_balance_enabled', $project->load_balance_enabled ?? false);
    $entryId = old('load_balance_entry_server_id', $project->load_balance_entry_server_id ?? null);
    $lbPort = old('load_balance_backend_port', $project->load_balance_backend_port ?? 80);
    $sticky = (bool) old('load_balance_sticky', $project->load_balance_sticky ?? false);
    $primaryId = old('server_id', $project->server_id ?? null);
    $lockLbDetails = $planBlocksLb && $lbOn;
    $diagramEntryId = (int) ($entryId ?: $primaryId ?: ($servers->first()?->id ?? 0));
@endphp
@if ($showLbSection)
<div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-4">
    <div>
        <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Load balancing</h2>
        <p class="text-[11px] text-slate-500 mt-1 leading-relaxed">
            <strong class="text-slate-400">Pro or Business</strong> — when enabled, one server acts as the <strong class="text-slate-400">NGINX load balancer</strong> (public DNS points here).
            Every deploy still updates <strong class="text-slate-400">all</strong> servers; the balancer proxies HTTP to your other VPSes on the backend port (default 80).
            Requires <strong class="text-slate-400">NGINX enabled</strong>, the same app reachable on every VPS at the backend port, and the balancer able to reach each backend host/port (open security groups / firewalls).
            With <strong class="text-slate-400">SSL</strong>, the first deploy uses HTTP on the balancer plus a small <strong class="text-slate-400">ACME-only folder</strong> (default <code class="text-slate-500">/var/www/stackpilot-acme</code>, configurable via <code class="text-slate-500">STACKPILOT_LB_ACME_WEBROOT</code>) so Let's Encrypt can verify the domain — this is <strong class="text-slate-400">not</strong> your app's deploy directory; your code still lives under each VPS’s deploy path and is reached via the backend port.
            After StackPilot has recorded certificate info (<strong class="text-slate-400">Check certificate</strong>), later deploys embed HTTPS on the balancer automatically.
        </p>
    </div>

    @if ($planBlocksLb)
        <div class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-[11px] text-amber-200/95 leading-relaxed">
            Your plan no longer includes load balancing. Uncheck below to turn it off (required before deploy), or <a href="{{ route('pricing') }}" class="text-amber-100 underline hover:no-underline">upgrade to Pro</a>.
        </div>
    @endif

    <label class="flex items-start gap-3 cursor-pointer">
        <input type="hidden" name="load_balance_enabled" value="0">
        <input type="checkbox" name="load_balance_enabled" value="1" id="load_balance_enabled"
               @checked($lbOn)
               class="mt-0.5 h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500">
        <span>
            <span class="text-sm font-medium text-slate-300">Enable load balancing</span>
            <span class="block text-[11px] text-slate-500 mt-0.5">Auto-generates an <code class="text-slate-500">upstream</code> + reverse proxy on the balancer. Custom NGINX config is ignored on the balancer while this is on; backend servers skip the public vhost so only the balancer serves your domain on port 80.</span>
        </span>
    </label>
    @error('load_balance_enabled')<p class="text-xs text-red-400">{{ $message }}</p>@enderror

    <div id="load-balance-fields" class="space-y-4 pt-1 {{ $lbOn ? '' : 'hidden' }}">
        @include('projects.partials.load-balancing-traffic-diagram', [
            'servers' => $servers,
            'entryServerId' => $diagramEntryId,
            'backendPort' => (int) $lbPort,
            'sticky' => $sticky,
            'interactive' => true,
        ])

        <div class="space-y-1.5">
            <label class="block text-xs font-medium text-slate-300" for="load_balance_entry_server_id">Load balancer server</label>
            <select id="load_balance_entry_server_id" name="load_balance_entry_server_id"
                    @disabled($lockLbDetails)
                    class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition appearance-none disabled:opacity-60">
                @foreach ($servers as $s)
                    <option value="{{ $s->id }}"
                        @selected((int) $entryId === $s->id || ($entryId === null && (int) $primaryId === $s->id))>
                        {{ $s->name }} ({{ $s->host }})
                    </option>
                @endforeach
            </select>
            @error('load_balance_entry_server_id')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="load_balance_backend_port">Backend HTTP port</label>
                <input id="load_balance_backend_port" name="load_balance_backend_port" type="number" min="1" max="65535"
                       value="{{ $lbPort }}"
                       @disabled($lockLbDetails)
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 transition disabled:opacity-60">
                <p class="text-[11px] text-slate-500">Port on each <em>backend</em> where the app listens (often 80 or a container publish port).</p>
                @error('load_balance_backend_port')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>
            <div class="flex items-end pb-1">
                <label class="flex items-center gap-2.5 cursor-pointer">
                    <input type="checkbox" name="load_balance_sticky" value="1" id="load_balance_sticky"
                           @checked($sticky)
                           @disabled($lockLbDetails)
                           class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500 disabled:opacity-60">
                    <span class="text-sm text-slate-300">Sticky sessions <span class="text-slate-500 text-xs">(ip_hash)</span></span>
                </label>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const cb = document.getElementById('load_balance_enabled');
    const box = document.getElementById('load-balance-fields');
    if (!cb || !box) return;
    function syncLbBox() { box.classList.toggle('hidden', !cb.checked); }
    cb.addEventListener('change', syncLbBox);
    syncLbBox();

    const jsonEl = document.getElementById('lb-diagram-servers-json');
    const select = document.getElementById('load_balance_entry_server_id');
    const portInput = document.getElementById('load_balance_backend_port');
    const stickyCb = document.getElementById('load_balance_sticky');
    const backendsEl = document.getElementById('lb-diagram-backends');
    const labelEl = document.getElementById('lb-diagram-balancer-label');
    const hostEl = document.getElementById('lb-diagram-balancer-host');
    const upstreamEl = document.getElementById('lb-diagram-upstream-label');
    if (!jsonEl || !select || !backendsEl || !labelEl || !hostEl) return;

    var servers = [];
    try {
        servers = JSON.parse(jsonEl.textContent || '[]');
    } catch (e) { return; }

    function escapeHtml(str) {
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function backendCard(s, port) {
        return '<div class="lb-diagram-backend rounded-lg border border-emerald-500/35 bg-emerald-500/10 px-3 py-2 text-center min-w-[120px] max-w-[200px] flex-1">' +
            '<span class="text-[10px] font-semibold uppercase tracking-wide text-emerald-300/90">Backend</span>' +
            '<p class="mt-1 font-mono text-[11px] text-emerald-200/95 break-all">' + escapeHtml(s.name) + '</p>' +
            '<p class="text-[10px] text-emerald-400/80 mt-0.5">' + escapeHtml(s.host) + ' · ' + port + '</p></div>';
    }
    function renderDiagram() {
        var entryId = parseInt(select.value, 10);
        var bal = servers.find(function (s) { return s.id === entryId; }) || servers[0];
        if (!bal) return;
        var port = parseInt(portInput && portInput.value, 10);
        if (isNaN(port) || port < 1) port = 80;
        if (port > 65535) port = 65535;
        var sticky = stickyCb && stickyCb.checked;
        labelEl.textContent = bal.name;
        hostEl.textContent = bal.host;
        if (upstreamEl) {
            upstreamEl.textContent = sticky ? 'ip_hash (sticky)' : 'Round-robin upstream';
        }
        var backends = servers.filter(function (s) { return s.id !== entryId; });
        backendsEl.innerHTML = backends.length
            ? backends.map(function (s) { return backendCard(s, port); }).join('')
            : '<p class="text-[11px] text-slate-500 w-full text-center py-2">Add another VPS to see backends here.</p>';
    }
    select.addEventListener('change', renderDiagram);
    if (portInput) portInput.addEventListener('input', renderDiagram);
    if (stickyCb) stickyCb.addEventListener('change', renderDiagram);
    renderDiagram();
})();
</script>
@endif
