@php
    /** @var \App\Models\UptimeCheck|null $check */
    $isEdit = $check !== null;
    $type = old('type', $check?->type ?? ($type ?? 'http'));
    $serverId = (int) old('server_id', $check?->server_id ?? ($serverId ?? 0));
@endphp

<form method="POST" action="{{ $formAction }}" class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-5">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    <div>
        <label class="block text-xs font-medium text-slate-300">Name</label>
        <input name="name" value="{{ old('name', $check?->name) }}" required
               class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200" placeholder="Homepage check" />
    </div>

    <div class="grid sm:grid-cols-2 gap-4">
        <div>
            <label class="block text-xs font-medium text-slate-300">Type</label>
            <select name="type" id="uptime-type"
                    class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200">
                <option value="http" @selected($type === 'http')>HTTP</option>
                <option value="tcp" @selected($type === 'tcp')>TCP</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-300">Attach to server (recommended)</label>
            <p class="mt-1 text-[11px] text-slate-500 leading-relaxed">Checks run from this server’s network. Without it, probes use the StackPilot host and may time out even when your site is up.</p>
            <select name="server_id" class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200">
                <option value="">—</option>
                @foreach ($servers as $s)
                    <option value="{{ $s->id }}" @selected($serverId === $s->id)>
                        {{ $s->name }} ({{ $s->host }}:{{ $s->port }})
                    </option>
                @endforeach
            </select>
        </div>
    </div>

    <div id="uptime-http-fields" class="rounded-lg border border-slate-800 bg-slate-950/40 p-4 space-y-4 {{ $type === 'tcp' ? 'hidden' : '' }}">
        <div>
            <label class="block text-xs font-medium text-slate-300">HTTP URL</label>
            <input name="url" value="{{ old('url', $check?->url) }}"
                   class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200 font-mono" placeholder="https://example.com/health" />
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-300">Expected status</label>
            <input name="expected_status" value="{{ old('expected_status', $check?->expected_status ?? 200) }}"
                   class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200" />
        </div>
    </div>

    <div id="uptime-tcp-fields" class="rounded-lg border border-slate-800 bg-slate-950/40 p-4 space-y-4 {{ $type === 'http' ? 'hidden' : '' }}">
        <div>
            <label class="block text-xs font-medium text-slate-300">TCP host</label>
            <input name="host" value="{{ old('host', $check?->host) }}"
                   class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200 font-mono" placeholder="1.2.3.4" />
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-300">TCP port</label>
            <input name="port" value="{{ old('port', $check?->port) }}"
                   class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200" placeholder="443" />
        </div>
    </div>

    <div class="grid sm:grid-cols-2 gap-4">
        <div>
            <label class="block text-xs font-medium text-slate-300">Interval (seconds)</label>
            <input name="interval_seconds" value="{{ old('interval_seconds', $check?->interval_seconds ?? 60) }}"
                   class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200" />
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-300">Timeout (seconds)</label>
            <input name="timeout_seconds" value="{{ old('timeout_seconds', $check?->timeout_seconds ?? 15) }}"
                   min="5" max="60"
                   class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200" />
            <p class="mt-1 text-[11px] text-slate-500">Use 15–30s for slow DNS or distant hosts.</p>
        </div>
    </div>

    <div class="grid sm:grid-cols-2 gap-4">
        <div>
            <label class="block text-xs font-medium text-slate-300">Failure threshold</label>
            <input name="failure_threshold" value="{{ old('failure_threshold', $check?->failure_threshold ?? 3) }}"
                   class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200" />
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-300">Recovery threshold</label>
            <input name="recovery_threshold" value="{{ old('recovery_threshold', $check?->recovery_threshold ?? 1) }}"
                   class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200" />
        </div>
    </div>

    <label class="inline-flex items-center gap-2 cursor-pointer">
        <input type="hidden" name="enabled" value="0">
        <input type="checkbox" name="enabled" value="1"
               {{ old('enabled', $check?->enabled ?? true) ? 'checked' : '' }}
               class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500">
        <span class="text-sm text-slate-300">Monitoring enabled</span>
    </label>

    <div class="flex items-center gap-3 pt-1">
        <button type="submit" class="rounded-lg bg-emerald-500/15 px-4 py-2 text-sm font-medium text-emerald-200 hover:bg-emerald-500/25 transition-colors">
            {{ $submitLabel }}
        </button>
        <a href="{{ $cancelUrl }}" class="text-sm text-slate-400 hover:text-slate-200">Cancel</a>
    </div>
</form>

<script>
document.getElementById('uptime-type')?.addEventListener('change', function () {
    const http = document.getElementById('uptime-http-fields');
    const tcp = document.getElementById('uptime-tcp-fields');
    const isHttp = this.value === 'http';
    http?.classList.toggle('hidden', !isHttp);
    tcp?.classList.toggle('hidden', isHttp);
});
</script>
