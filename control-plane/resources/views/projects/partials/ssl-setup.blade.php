{{--
    Guided HTTPS setup: domain + email → DNS check → issue in background → live status.
    Expects $project and $canManage.
--}}
@php
    $sslState = $project->ssl_setup_status ?? ($project->ssl_enabled ? 'active' : 'idle');
    $sslStatus = $project->sslStatus();
    $sslDays = $project->sslDaysRemaining();
    $domainValue = old('domain', $project->nginx_domain);
    $sslStrings = [
        'issuing' => __('Setting up…'),
        'active' => __('Active'),
        'failed' => __('Failed'),
        'idle' => __('Not set up'),
        'points' => __('points to this server'),
        'wrong' => __('points to :ips — change the A record to :server', ['ips' => '__IPS__', 'server' => '__SERVER__']),
        'none' => __('no A record yet — add one pointing to :server', ['server' => '__SERVER__']),
        'dnsOk' => __('DNS looks good. You can set up HTTPS.'),
        'dnsBad' => __('Fix DNS first (changes can take a few minutes). You can still try if you use a proxy.'),
        'live' => __('HTTPS is live.'),
        'confirmRenew' => __('Renew the certificate now?'),
    ];
@endphp

<div id="ssl-panel" class="mt-4 border-t border-slate-800 pt-4 space-y-3"
     data-state="{{ $sslState }}"
     data-status-url="{{ route('ssl.status', $project) }}"
     data-dns-url="{{ route('ssl.dns-check', $project) }}"
     data-setup-url="{{ route('ssl.setup', $project) }}"
     data-check-url="{{ route('ssl.check', $project) }}"
     data-renew-url="{{ route('ssl.renew', $project) }}">

    <div class="flex items-center justify-between gap-2">
        <p class="text-xs font-semibold text-slate-300">{{ __('HTTPS certificate') }}</p>
        <span id="ssl-state-badge" class="text-[11px]"></span>
    </div>

    {{-- Active certificate summary --}}
    <div id="ssl-active" class="{{ $sslState === 'active' ? '' : 'hidden' }} space-y-2">
        <p class="text-xs text-slate-400">
            <span class="text-slate-200 font-mono">{{ $project->nginx_domain }}</span>
            @if ($project->ssl_include_www) <span class="text-slate-500">+ www</span> @endif
        </p>
        <p id="ssl-expiry" class="text-xs">
            @if ($sslStatus === 'valid')
                <span class="text-emerald-300">✓ {{ __('Valid · :days days left · renews automatically', ['days' => $sslDays]) }}</span>
            @elseif ($sslStatus === 'expiring')
                <span class="text-amber-300">⚠ {{ __('Expiring in :days days', ['days' => $sslDays]) }}</span>
            @elseif ($sslStatus === 'expired')
                <span class="text-red-300">✗ {{ __('Expired') }}</span>
            @else
                <span class="text-slate-500">{{ __('Not checked yet') }}</span>
            @endif
            @if ($project->ssl_checked_at)
                <span class="text-[10px] text-slate-600">· {{ __('checked :when', ['when' => $project->ssl_checked_at->diffForHumans()]) }}</span>
            @endif
        </p>
        <div class="flex flex-wrap gap-2">
            <button type="button" data-ssl-action="check" class="rounded border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs text-slate-300 hover:bg-slate-700">{{ __('Check certificate') }}</button>
            @if ($canManage)
                <button type="button" data-ssl-action="renew" class="rounded border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs text-slate-300 hover:bg-slate-700">{{ __('Renew now') }}</button>
                <button type="button" data-ssl-action="edit" class="rounded px-2 py-1.5 text-xs text-slate-400 hover:text-slate-200">{{ __('Change domain') }}</button>
            @endif
        </div>
    </div>

    {{-- Setup form --}}
    @if ($canManage)
        <form id="ssl-form" class="{{ in_array($sslState, ['idle', 'failed'], true) ? '' : 'hidden' }} space-y-3" onsubmit="return false">
            <p class="text-[11px] text-slate-500">
                {{ __('Free Let’s Encrypt certificate, installed on your server and renewed automatically. Your domain’s A record must point to this server first.') }}
            </p>
            <div class="grid gap-2 sm:grid-cols-2">
                <div class="space-y-1">
                    <label for="ssl-domain" class="block text-[11px] font-medium text-slate-400">{{ __('Domain') }}</label>
                    <input id="ssl-domain" name="domain" type="text" inputmode="url" autocomplete="off" spellcheck="false"
                           value="{{ $domainValue }}" placeholder="app.example.com"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 font-mono outline-none focus:border-sky-500">
                </div>
                <div class="space-y-1">
                    <label for="ssl-email" class="block text-[11px] font-medium text-slate-400">{{ __('Email for expiry notices') }}</label>
                    <input id="ssl-email" name="email" type="email" autocomplete="email"
                           value="{{ $project->ssl_email ?? auth()->user()?->email }}"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-sky-500">
                </div>
            </div>
            <label class="flex items-center gap-2 text-xs text-slate-400">
                <input id="ssl-www" type="checkbox" @checked($project->ssl_include_www) class="h-3.5 w-3.5">
                {{ __('Also cover www (for example www.example.com)') }}
            </label>

            <div id="ssl-dns" class="hidden rounded-lg border border-slate-800 bg-slate-950/60 p-3 text-xs space-y-1"></div>

            <div class="flex flex-wrap gap-2">
                <button type="button" data-ssl-action="dns" class="rounded border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs text-slate-300 hover:bg-slate-700">{{ __('1. Check DNS') }}</button>
                <button type="button" data-ssl-action="setup" class="rounded bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400">{{ __('2. Set up HTTPS') }}</button>
            </div>
        </form>
    @elseif ($sslState !== 'active')
        <p class="text-xs text-slate-500">{{ __('A workspace admin can set up HTTPS for this project.') }}</p>
    @endif

    {{-- Progress / errors --}}
    <div id="ssl-progress" class="{{ $sslState === 'issuing' ? '' : 'hidden' }} flex items-center gap-2 text-xs text-sky-300">
        <span class="h-3 w-3 animate-spin rounded-full border-2 border-sky-400 border-t-transparent"></span>
        {{ __('Issuing certificate… this usually takes under a minute. You can leave this page.') }}
    </div>
    <div id="ssl-error" class="{{ $sslState === 'failed' && $project->ssl_setup_error ? '' : 'hidden' }} rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-xs text-red-200">{{ $project->ssl_setup_error }}</div>
    <details id="ssl-log-wrap" class="{{ $project->ssl_setup_log ? '' : 'hidden' }}">
        <summary class="cursor-pointer text-[11px] text-slate-500 hover:text-slate-300">{{ __('Show server log') }}</summary>
        <pre id="ssl-log" class="mt-2 max-h-48 overflow-auto rounded bg-slate-950 border border-slate-800 p-3 font-mono text-[11px] text-slate-400 whitespace-pre-wrap">{{ $project->ssl_setup_log }}</pre>
    </details>
    <div id="ssl-output" class="hidden rounded bg-slate-950 border border-slate-800 p-3 font-mono text-[11px] text-slate-400 whitespace-pre-wrap"></div>
</div>

<script>
(function () {
    const panel = document.getElementById('ssl-panel');
    if (!panel || !window.axios) return;
    const $ = (id) => document.getElementById(id);
    const T = {!! json_encode($sslStrings, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!};
    const colors = { active: 'text-emerald-300', issuing: 'text-sky-300', failed: 'text-red-300', idle: 'text-slate-500' };
    let timer = null;

    function setState(state) {
        panel.dataset.state = state;
        const badge = $('ssl-state-badge');
        badge.textContent = T[state] || state;
        badge.className = 'text-[11px] ' + (colors[state] || '');
        $('ssl-progress').classList.toggle('hidden', state !== 'issuing');
        $('ssl-active').classList.toggle('hidden', state !== 'active');
        $('ssl-form')?.classList.toggle('hidden', !(state === 'idle' || state === 'failed'));
    }

    function formData() {
        return {
            domain: $('ssl-domain')?.value.trim(),
            email: $('ssl-email')?.value.trim() || null,
            include_www: $('ssl-www')?.checked ? 1 : 0,
        };
    }

    function showError(msg) {
        const el = $('ssl-error');
        el.textContent = msg || '';
        el.classList.toggle('hidden', !msg);
    }

    function errorFrom(e) {
        const d = e.response?.data || {};
        if (d.errors) return Object.values(d.errors).flat().join(' ');
        return d.message || e.message;
    }

    function render(data) {
        setState(data.status);
        showError(data.status === 'failed' ? data.error : '');
        if (data.log) { $('ssl-log').textContent = data.log; $('ssl-log-wrap').classList.remove('hidden'); }
        if (data.status === 'active' && data.expires_at) {
            $('ssl-expiry').textContent = `✓ ${T.live} ${data.expires_at} (${data.days}d)`;
            $('ssl-expiry').className = 'text-xs text-emerald-300';
        }
    }

    function poll() {
        clearTimeout(timer);
        timer = setTimeout(async () => {
            try {
                const { data } = await axios.get(panel.dataset.statusUrl);
                render(data);
                if (data.status === 'issuing') poll();
            } catch { poll(); }
        }, 3000);
    }

    async function dns() {
        const box = $('ssl-dns');
        showError('');
        try {
            const { data } = await axios.post(panel.dataset.dnsUrl, formData());
            const server = (data.server_ips || []).join(', ') || '?';
            box.innerHTML = '';
            (data.names || []).forEach((n) => {
                const row = document.createElement('div');
                const msg = n.ok ? T.points
                    : (n.ips.length ? T.wrong.replace('__IPS__', n.ips.join(', ')) : T.none).replace('__SERVER__', server);
                row.textContent = `${n.ok ? '✓' : '✗'} ${n.name} — ${msg}`;
                row.className = n.ok ? 'text-emerald-300' : 'text-amber-300';
                box.appendChild(row);
            });
            const summary = document.createElement('div');
            summary.className = 'pt-1 text-slate-400';
            summary.textContent = data.ok ? T.dnsOk : T.dnsBad;
            box.appendChild(summary);
            box.classList.remove('hidden');
        } catch (e) { showError(errorFrom(e)); }
    }

    async function setup() {
        showError('');
        try {
            const { data } = await axios.post(panel.dataset.setupUrl, formData());
            render(data);
            poll();
        } catch (e) { showError(errorFrom(e)); }
    }

    async function renew() {
        if (!confirm(T.confirmRenew)) return;
        try {
            const { data } = await axios.post(panel.dataset.renewUrl);
            render(data);
            poll();
        } catch (e) { showError(errorFrom(e)); }
    }

    async function check() {
        const out = $('ssl-output');
        try {
            const { data } = await axios.post(panel.dataset.checkUrl);
            out.textContent = data.ok ? `${data.expires_at} · ${data.days}d · ${data.status}` : (data.error || '');
        } catch (e) { out.textContent = errorFrom(e); }
        out.classList.remove('hidden');
    }

    panel.addEventListener('click', (ev) => {
        const action = ev.target.closest('[data-ssl-action]')?.dataset.sslAction;
        if (!action) return;
        ({ dns, setup, renew, check, edit: () => setState('idle') })[action]?.();
    });

    setState(panel.dataset.state);
    if (panel.dataset.state === 'issuing') poll();
})();
</script>
