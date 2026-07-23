@php
    /** @var \App\Models\UptimeCheck|null $check */
    $isEdit = $check !== null;
    $type = old('type', $check?->type ?? ($type ?? 'http'));
    $serverId = (int) old('server_id', $check?->server_id ?? ($serverId ?? 0));
@endphp

<form method="POST" action="{{ $formAction }}" class="panel p-5 space-y-5">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    <div class="space-y-1.5">
        <label class="block text-xs font-medium text-slate-300" for="uptime-name">Name</label>
        <input id="uptime-name" name="name" value="{{ old('name', $check?->name) }}" required
               class="field" placeholder="Homepage" />
    </div>

    <div class="grid sm:grid-cols-2 gap-4">
        <div class="space-y-1.5">
            <label class="block text-xs font-medium text-slate-300" for="uptime-type">Type</label>
            <select name="type" id="uptime-type" class="field">
                <option value="http" @selected($type === 'http')>HTTP</option>
                <option value="tcp" @selected($type === 'tcp')>TCP</option>
            </select>
        </div>
        <div class="space-y-1.5">
            <label class="block text-xs font-medium text-slate-300" for="uptime-server">Run from server</label>
            <select id="uptime-server" name="server_id" class="field">
                <option value="">Not attached</option>
                @foreach ($servers as $s)
                    <option value="{{ $s->id }}" @selected($serverId === $s->id)>
                        {{ $s->name }} ({{ $s->host }}:{{ $s->port }})
                    </option>
                @endforeach
            </select>
            <p class="text-[11px] text-slate-500 leading-relaxed">
                Recommended. Probes use that server’s network. Without it, checks run from the control plane and may fail even when your site is fine.
            </p>
        </div>
    </div>

    <div id="uptime-http-fields" class="rounded-lg border border-slate-800 bg-slate-950/40 p-4 space-y-4 {{ $type === 'tcp' ? 'hidden' : '' }}">
        <div class="space-y-1.5">
            <label class="block text-xs font-medium text-slate-300" for="uptime-url">HTTP URL</label>
            <input id="uptime-url" name="url" value="{{ old('url', $check?->url) }}"
                   class="field font-mono" placeholder="https://example.com/health" />
        </div>
        <div class="space-y-1.5">
            <label class="block text-xs font-medium text-slate-300" for="uptime-expected">Expected status</label>
            <input id="uptime-expected" name="expected_status" value="{{ old('expected_status', $check?->expected_status ?? 200) }}"
                   class="field" />
        </div>
    </div>

    <div id="uptime-tcp-fields" class="rounded-lg border border-slate-800 bg-slate-950/40 p-4 space-y-4 {{ $type === 'http' ? 'hidden' : '' }}">
        <div class="space-y-1.5">
            <label class="block text-xs font-medium text-slate-300" for="uptime-host">TCP host</label>
            <input id="uptime-host" name="host" value="{{ old('host', $check?->host) }}"
                   class="field font-mono" placeholder="1.2.3.4" />
        </div>
        <div class="space-y-1.5">
            <label class="block text-xs font-medium text-slate-300" for="uptime-port">TCP port</label>
            <input id="uptime-port" name="port" value="{{ old('port', $check?->port) }}"
                   class="field" placeholder="443" />
        </div>
    </div>

    <details class="rounded-lg border border-slate-800 bg-slate-950/30 overflow-hidden group">
        <summary class="cursor-pointer list-none px-4 py-3 flex items-center justify-between gap-3 select-none hover:bg-slate-900/40 transition-colors">
            <div>
                <p class="text-sm font-medium text-slate-200">Timing &amp; thresholds</p>
                <p class="text-[11px] text-slate-500 mt-0.5">How often we check, and when to open or close an incident.</p>
            </div>
            <span class="text-xs text-sky-400 group-open:hidden">Show</span>
            <span class="text-xs text-slate-500 hidden group-open:inline">Hide</span>
        </summary>
        <div class="border-t border-slate-800 px-4 py-4 space-y-4">
            <div class="grid sm:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="uptime-interval">Interval (seconds)</label>
                    <input id="uptime-interval" name="interval_seconds" value="{{ old('interval_seconds', $check?->interval_seconds ?? 60) }}"
                           class="field" />
                </div>
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="uptime-timeout">Timeout (seconds)</label>
                    <input id="uptime-timeout" name="timeout_seconds" value="{{ old('timeout_seconds', $check?->timeout_seconds ?? 15) }}"
                           min="5" max="60" class="field" />
                    <p class="text-[11px] text-slate-500">Try 15–30s for slow DNS or distant hosts.</p>
                </div>
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="uptime-fail">Failures before incident</label>
                    <input id="uptime-fail" name="failure_threshold" value="{{ old('failure_threshold', $check?->failure_threshold ?? 3) }}"
                           class="field" />
                </div>
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="uptime-recover">Successes to recover</label>
                    <input id="uptime-recover" name="recovery_threshold" value="{{ old('recovery_threshold', $check?->recovery_threshold ?? 1) }}"
                           class="field" />
                </div>
            </div>
        </div>
    </details>

    <label class="inline-flex items-center gap-2 cursor-pointer">
        <input type="hidden" name="enabled" value="0">
        <input type="checkbox" name="enabled" value="1"
               {{ old('enabled', $check?->enabled ?? true) ? 'checked' : '' }}
               class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-sky-500 focus:ring-sky-500/50">
        <span class="text-sm text-slate-300">Monitoring on</span>
    </label>

    <div class="flex items-center gap-3 pt-1">
        <button type="submit" class="btn-primary">{{ $submitLabel }}</button>
        <a href="{{ $cancelUrl }}" class="btn-ghost">Cancel</a>
    </div>
</form>
