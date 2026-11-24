@extends('layouts.app')
@section('title', __('Domains & HTTPS'))

@section('breadcrumb')
    <span class="text-sm text-slate-400">{{ __('Domains & HTTPS') }}</span>
@endsection

@php
    $stateBadge = [
        'active' => ['emerald', __('HTTPS active')],
        'expiring' => ['amber', __('Expiring soon')],
        'expired' => ['red', __('Expired')],
        'mismatch' => ['red', __('Wrong certificate')],
        'http' => ['amber', __('HTTP only')],
        'issuing' => ['sky', __('Setting up…')],
        'failed' => ['red', __('Setup failed')],
    ];
    $jsStrings = [
        'active' => __('HTTPS active'), 'issuing' => __('Setting up…'), 'failed' => __('Setup failed'),
        'http' => __('HTTP only'), 'expiring' => __('Expiring soon'), 'expired' => __('Expired'), 'mismatch' => __('Wrong certificate'),
        'verified' => __('Verified from the internet'), 'notPublic' => __('Not reachable from the internet yet'),
        'until' => __('valid until'), 'scanning' => __('Scanning…'), 'confirmRenew' => __('Renew this certificate now?'),
        'working' => __('Working…'), 'issueAnyway' => __('Issue anyway'),
    ];
    $btnPrimary = 'rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400 disabled:opacity-50';
    $btnGhost = 'rounded-lg border border-slate-700 px-3 py-1.5 text-xs text-slate-300 hover:border-slate-500 disabled:opacity-50';
    $input = 'w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-sky-500';
@endphp

@section('content')
<div class="w-full space-y-6" id="domains-page">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">{{ __('Domains & HTTPS') }}</h1>
            <p class="mt-1 text-sm text-slate-400">
                {{ __('Read live from each server’s NGINX and the certificates it serves. Enable HTTPS on any domain with one click.') }}
            </p>
        </div>
        @if ($servers->count() > 1)
            <form method="GET" class="flex items-center gap-2">
                <label for="server-filter" class="text-xs text-slate-500">{{ __('Server') }}</label>
                <select id="server-filter" name="server" onchange="this.form.submit()"
                        class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200">
                    <option value="0">{{ __('All servers') }}</option>
                    @foreach ($servers as $s)
                        <option value="{{ $s->id }}" @selected($serverId === $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </form>
        @endif
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-slate-700 bg-slate-900/60 px-4 py-3 text-sm text-slate-300">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{{ session('error') }}</div>
    @endif

    @if (count($groups) === 0)
        @include('partials.empty-state', [
            'title' => __('No servers yet'),
            'description' => __('Connect a VPS over SSH to start deploying.'),
            'icon' => 'M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2',
            'ctaHref' => route('servers.create'),
            'ctaLabel' => __('Add a server'),
        ])
    @endif

    @foreach ($groups as $g)
        @php
            $server = $g['server'];
            $manage = $canManage($server);
        @endphp
        <section class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden" data-server
                 @if ($manage && ! $server->domains_scanned_at) data-auto-scan="{{ route('servers.domains.scan', $server) }}" @endif>
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 px-4 py-3">
                <div class="min-w-0">
                    <a href="{{ route('servers.show', $server) }}" class="text-sm font-semibold text-slate-100 hover:text-white">{{ $server->name }}</a>
                    <span class="ml-1 font-mono text-xs text-slate-500">{{ $server->host }}</span>
                    <p class="text-[11px] text-slate-500" data-scan-note>
                        @if ($server->domains_scanned_at)
                            {{ __('Scanned :when', ['when' => $server->domains_scanned_at->diffForHumans()]) }}
                        @else
                            {{ __('Reading this server’s NGINX…') }}
                        @endif
                        @if ($server->domains_scan_error)
                            · <span class="text-red-300">{{ $server->domains_scan_error }}</span>
                        @endif
                    </p>
                </div>
                @if ($manage)
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="{{ $btnPrimary }}" data-toggle-add>{{ __('+ Add domain & HTTPS') }}</button>
                        <form method="POST" action="{{ route('servers.domains.scan', $server) }}" data-scan-form>
                            @csrf
                            <button type="submit" class="{{ $btnGhost }}">{{ __('Rescan') }}</button>
                        </form>
                    </div>
                @endif
            </header>

            {{-- One click: domain → NGINX site → certificate → verified --}}
            @if ($manage)
                <form class="hidden border-b border-slate-800 bg-slate-950/40 px-4 py-4 space-y-3" data-add-form
                      data-url="{{ route('servers.domains.add', $server) }}" onsubmit="return false">
                    <p class="text-xs text-slate-400">
                        {!! __('Point the domain’s A record to :ip first. sshship creates the NGINX site if needed, issues a free Let’s Encrypt certificate and checks it from the internet.', ['ip' => '<span class="font-mono text-slate-200">'.e($server->host).'</span>']) !!}
                    </p>
                    <div class="grid gap-2 sm:grid-cols-[1fr_auto_auto]">
                        <input name="hostname" type="text" inputmode="url" autocomplete="off" spellcheck="false" required
                               placeholder="app.example.com" class="{{ $input }} font-mono">
                        <select name="type" class="{{ $input }} sm:w-auto" data-type>
                            <option value="proxy">{{ __('Serves an app on port') }}</option>
                            <option value="static">{{ __('Serves a folder') }}</option>
                        </select>
                        <input name="port" type="number" min="1" max="65535" value="3000" class="{{ $input }} sm:w-28" data-port aria-label="{{ __('Port') }}">
                        <input name="root" type="text" value="/var/www/html" class="{{ $input }} hidden font-mono sm:col-start-3 sm:w-48" data-root aria-label="{{ __('Folder') }}">
                    </div>
                    <p class="text-[11px] text-slate-500">{{ __('If NGINX already has a site for this domain, it is kept as is and only HTTPS is added.') }}</p>
                    <div class="flex flex-wrap items-center gap-3">
                        <label class="flex items-center gap-2 text-xs text-slate-400">
                            <input name="www" type="checkbox" value="1" class="h-3.5 w-3.5"> {{ __('Also cover www') }}
                        </label>
                        <button type="button" class="{{ $btnPrimary }}" data-add-submit>{{ __('Set up domain & HTTPS') }}</button>
                        <button type="button" class="{{ $btnGhost }} hidden" data-add-force>{{ __('Issue anyway') }}</button>
                    </div>
                    <div class="hidden rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-200" data-add-error></div>
                </form>
            @endif

            @if ($g['domains']->isEmpty() && $g['pending']->isEmpty())
                <p class="px-4 py-6 text-center text-xs text-slate-500">
                    {{ $server->domains_scanned_at ? __('No domains found in this server’s NGINX configuration. Use “Add domain & HTTPS” to set one up.') : __('Reading this server’s NGINX…') }}
                </p>
            @endif

            <ul class="divide-y divide-slate-800/60">
                {{-- Live from the server --}}
                @foreach ($g['domains'] as $d)
                    @php
                        $state = $d->state();
                        [$tone, $label] = $stateBadge[$state];
                    @endphp
                    <li class="px-4 py-3" data-domain-row data-id="{{ $d->id }}" data-state="{{ $state }}"
                        data-status-url="{{ route('server-domains.status', $d) }}"
                        data-enable-url="{{ route('server-domains.enable', $d) }}"
                        data-renew-url="{{ route('server-domains.renew', $d) }}">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-4">
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-mono text-sm text-slate-100">
                                    @if ($d->httpsActive())
                                        <a href="https://{{ $d->hostname }}" target="_blank" rel="noopener" class="hover:underline">{{ $d->hostname }}</a>
                                    @else
                                        {{ $d->hostname }}
                                    @endif
                                </p>
                                <p class="mt-0.5 truncate text-[11px] text-slate-500" data-detail>
                                    @if ($d->project)
                                        <a href="{{ route('projects.show', $d->project) }}" class="hover:text-slate-300">{{ $d->project->name }}</a> ·
                                    @endif
                                    @if ($d->nginx_file)<span class="font-mono">{{ $d->nginx_file }}</span>@endif
                                    @if ($d->certificate_expires_at)
                                        · {{ $d->certificate_issuer ?: __('certificate') }}, {{ __('valid until') }} {{ $d->certificate_expires_at->toDateString() }}
                                    @endif
                                    @if ($d->verified_public === true) · <span class="text-emerald-400">{{ __('Verified from the internet') }}</span>@endif
                                    @if ($d->verified_public === false) · <span class="text-amber-300">{{ __('Not reachable from the internet yet') }}</span>@endif
                                </p>
                            </div>
                            <div class="flex items-center gap-3 sm:justify-end">
                                <span data-badge class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] font-medium {{ \App\Support\HttpsState::badgeClass($tone) }}">
                                    @if ($state === 'issuing')<span class="h-2.5 w-2.5 animate-spin rounded-full border-2 border-current border-t-transparent"></span>@endif
                                    {{ $label }}
                                    @if (in_array($state, ['active', 'expiring'], true) && $d->daysLeft() !== null) · {{ __(':days d', ['days' => $d->daysLeft()]) }}@endif
                                </span>
                                @if ($manage)
                                    <span data-actions class="{{ $state === 'issuing' ? 'hidden' : '' }}">
                                        @if (in_array($state, ['http', 'failed', 'mismatch'], true))
                                            <button type="button" data-action="enable" class="{{ $btnPrimary }}">{{ $state === 'failed' ? __('Retry') : __('Enable HTTPS') }}</button>
                                        @elseif (in_array($state, ['expired', 'expiring'], true))
                                            <button type="button" data-action="renew" class="{{ $btnPrimary }}">{{ __('Renew') }}</button>
                                        @elseif ($state === 'active')
                                            <button type="button" data-action="renew" class="{{ $btnGhost }}">{{ __('Renew now') }}</button>
                                        @endif
                                    </span>
                                @endif
                            </div>
                        </div>
                        <div data-error class="{{ $state === 'failed' && $d->ssl_error ? '' : 'hidden' }} mt-2 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-xs text-red-200">{{ $d->ssl_error }}</div>
                        <details data-log-wrap class="{{ $d->ssl_log && $state !== 'active' ? '' : 'hidden' }} mt-2">
                            <summary class="cursor-pointer text-[11px] text-slate-500 hover:text-slate-300">{{ __('Show server log') }}</summary>
                            <pre data-log class="mt-2 max-h-48 overflow-auto rounded border border-slate-800 bg-slate-950 p-3 font-mono text-[11px] text-slate-400 whitespace-pre-wrap">{{ $d->ssl_log }}</pre>
                        </details>
                    </li>
                @endforeach

                {{-- Project domains that are not (yet) in this server's NGINX --}}
                @foreach ($g['pending'] as $row)
                    @php
                        $p = $row['project'];
                        $h = $row['https'];
                        $firstName = $h['domain'] ? explode(' ', $h['domain'])[0] : null;
                    @endphp
                    <li class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:gap-4">
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-mono text-sm {{ $h['domain'] ? 'text-slate-300' : 'text-slate-500' }}">{{ $h['domain'] ?? __('no domain') }}</p>
                            <p class="mt-0.5 text-[11px] text-slate-500">
                                <a href="{{ route('projects.show', $p) }}" class="hover:text-slate-300">{{ $p->name }}</a>
                                · {{ $h['domain'] ? __('not found in NGINX on this server yet') : __('project has no domain') }}
                            </p>
                        </div>
                        <div class="flex items-center gap-3 sm:justify-end">
                            <span class="inline-flex rounded-full border px-2 py-0.5 text-[11px] {{ \App\Support\HttpsState::badgeClass($h['tone']) }}">{{ $h['label'] }}</span>
                            @if ($manage && $firstName && ! filter_var($firstName, FILTER_VALIDATE_IP) && $h['key'] !== 'issuing')
                                {{-- One click: prefill "Add domain & HTTPS" with this project's domain and port --}}
                                <button type="button" class="{{ $btnPrimary }}" data-prefill-add
                                        data-hostname="{{ $firstName }}" data-port="{{ $p->nginx_upstream_port ?: 3000 }}">
                                    {{ __('Enable HTTPS') }}
                                </button>
                            @elseif ($h['action'])
                                <a href="{{ $h['url'] }}" class="{{ $btnGhost }}">{{ $h['action'] }}</a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
</div>

<script>
(function () {
    const T = {!! json_encode($jsStrings, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!};
    const page = document.getElementById('domains-page');
    if (!page || !window.axios) return;
    const tones = {
        active: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300',
        expiring: 'border-amber-500/30 bg-amber-500/10 text-amber-300',
        http: 'border-amber-500/30 bg-amber-500/10 text-amber-300',
        issuing: 'border-sky-500/30 bg-sky-500/10 text-sky-300',
        failed: 'border-red-500/30 bg-red-500/10 text-red-300',
        expired: 'border-red-500/30 bg-red-500/10 text-red-300',
        mismatch: 'border-red-500/30 bg-red-500/10 text-red-300',
    };
    const errorFrom = (e) => {
        const d = e.response?.data || {};
        if (d.errors) return Object.values(d.errors).flat().join(' ');
        return d.message || e.message;
    };

    // ── Domain rows: enable / renew + live status ───────────────────────────
    function render(row, d) {
        row.dataset.state = d.state;
        const badge = row.querySelector('[data-badge]');
        badge.className = 'inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] font-medium ' + (tones[d.state] || '');
        badge.textContent = (T[d.state] || d.state) + (d.days !== null && (d.state === 'active' || d.state === 'expiring') ? ` · ${d.days}d` : '');
        if (d.state === 'issuing') {
            const spin = document.createElement('span');
            spin.className = 'h-2.5 w-2.5 animate-spin rounded-full border-2 border-current border-t-transparent';
            badge.prepend(spin);
        }
        const err = row.querySelector('[data-error]');
        err.textContent = d.state === 'failed' ? (d.error || '') : (d.state === 'active' && d.verified_public === false ? (d.error || T.notPublic) : '');
        err.classList.toggle('hidden', !err.textContent);
        if (d.log) {
            row.querySelector('[data-log]').textContent = d.log;
            row.querySelector('[data-log-wrap]').classList.toggle('hidden', d.state === 'active');
        }
        row.querySelector('[data-actions]')?.classList.toggle('hidden', d.state === 'issuing');
    }

    function poll(row, onDone) {
        setTimeout(async () => {
            try {
                const { data } = await axios.get(row.dataset.statusUrl);
                render(row, data);
                if (data.state === 'issuing') return poll(row, onDone);
                onDone?.(data);
            } catch { poll(row, onDone); }
        }, 3000);
    }

    // Finished jobs re-render the whole row (new buttons, issuer, "verified") — reload is simplest.
    const reloadWhenDone = () => window.location.reload();

    page.addEventListener('click', async (ev) => {
        const btn = ev.target.closest('[data-action]');
        if (!btn) return;
        const row = btn.closest('[data-domain-row]');
        const action = btn.dataset.action;
        if (action === 'renew' && row.dataset.state === 'active' && !confirm(T.confirmRenew)) return;
        btn.disabled = true;
        try {
            const { data } = await axios.post(action === 'renew' ? row.dataset.renewUrl : row.dataset.enableUrl);
            render(row, data);
            poll(row, reloadWhenDone);
        } catch (e) {
            btn.disabled = false;
            const err = row.querySelector('[data-error]');
            err.textContent = errorFrom(e);
            err.classList.remove('hidden');
        }
    });

    document.querySelectorAll('[data-domain-row][data-state="issuing"]').forEach((r) => poll(r, reloadWhenDone));

    // ── Add domain & HTTPS ──────────────────────────────────────────────────
    document.querySelectorAll('[data-server]').forEach((section) => {
        const form = section.querySelector('[data-add-form]');
        if (!form) return;
        const typeSel = form.querySelector('[data-type]');
        const syncType = () => {
            form.querySelector('[data-port]').classList.toggle('hidden', typeSel.value !== 'proxy');
            form.querySelector('[data-root]').classList.toggle('hidden', typeSel.value !== 'static');
        };
        typeSel.addEventListener('change', syncType);
        section.querySelector('[data-toggle-add]')?.addEventListener('click', () => {
            form.classList.toggle('hidden');
            form.querySelector('[name=hostname]').focus();
        });

        const errBox = form.querySelector('[data-add-error]');
        const forceBtn = form.querySelector('[data-add-force]');
        const submit = async (force) => {
            const fd = new FormData(form);
            const body = {
                hostname: (fd.get('hostname') || '').toString().trim(),
                type: fd.get('type'),
                port: fd.get('port') || null,
                root: fd.get('root') || null,
                www: fd.get('www') ? 1 : 0,
                force: force ? 1 : 0,
            };
            errBox.classList.add('hidden');
            forceBtn.classList.add('hidden');
            const btn = form.querySelector('[data-add-submit]');
            btn.disabled = true;
            const label = btn.textContent;
            btn.textContent = T.working;
            try {
                await axios.post(form.dataset.url, body);
                window.location.reload(); // new row appears with live progress
            } catch (e) {
                errBox.textContent = errorFrom(e);
                errBox.classList.remove('hidden');
                if (e.response?.data?.dns_mismatch) forceBtn.classList.remove('hidden');
                btn.disabled = false;
                btn.textContent = label;
            }
        };
        form.querySelector('[data-add-submit]').addEventListener('click', () => submit(false));
        forceBtn.addEventListener('click', () => submit(true));

        // Project domains not in NGINX yet: open the form pre-filled, so it's one more click.
        section.querySelectorAll('[data-prefill-add]').forEach((b) => b.addEventListener('click', () => {
            form.classList.remove('hidden');
            form.querySelector('[name=hostname]').value = b.dataset.hostname;
            typeSel.value = 'proxy';
            form.querySelector('[name=port]').value = b.dataset.port;
            syncType();
            form.scrollIntoView({ behavior: 'smooth', block: 'center' });
            submit(false);
        }));
    });

    // ── Scans ───────────────────────────────────────────────────────────────
    document.querySelectorAll('[data-scan-form] button').forEach((b) => {
        b.closest('form').addEventListener('submit', () => { b.disabled = true; b.textContent = T.scanning; });
    });
    // Never-scanned servers: scan right away (no queue worker needed), then refresh.
    document.querySelectorAll('[data-auto-scan]').forEach(async (section) => {
        const note = section.querySelector('[data-scan-note]');
        if (note) note.textContent = T.scanning;
        try {
            await axios.post(section.dataset.autoScan, {}, { headers: { Accept: 'application/json' } });
        } catch (e) {
            if (note) note.textContent = errorFrom(e);
            return;
        }
        window.location.reload();
    });
})();
</script>
@endsection
