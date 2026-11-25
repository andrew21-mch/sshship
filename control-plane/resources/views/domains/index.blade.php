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
        'steps' => [
            'dns' => [__('Check DNS'), __('Does the domain point to this server?')],
            'site' => [__('Create NGINX site'), __('Only if NGINX has no site for this domain yet')],
            'prepare' => [__('Prepare server'), __('sudo access, NGINX and certbot (installed if missing)')],
            'request' => [__('Request certificate'), __('Let’s Encrypt checks the domain over HTTP (port 80)')],
            'renewal' => [__('Schedule renewal'), __('Certificates renew automatically before they expire')],
            'scan' => [__('Check NGINX serves it'), __('Read the certificate NGINX now serves on port 443')],
            'verify' => [__('Verify from the internet'), __('Open https:// from outside the server')],
        ],
        'stepStatus' => [
            'pending' => __('Waiting'), 'running' => __('Running'), 'done' => __('Done'),
            'warning' => __('Warning'), 'failed' => __('Failed'), 'skipped' => __('Skipped'),
        ],
        'bannerRunning' => __('Working on it — each step updates here as it finishes.'),
        'bannerDone' => __('HTTPS is live and verified from the internet.'),
        'bannerFailed' => __('Stopped at “:step”.'),
        'waitingWorker' => __('Waiting for a background worker to start… If this stays here for more than a minute, the queue worker is not running on the control plane.'),
        'showOutput' => __('Server output'),
        'sudoPrompt' => __('The SSH user “:user” can use sudo, but sudo asks for a password. Enter it once and the run continues.'),
        'sudoWrong' => __('The saved sudo password for “:user” was rejected. Enter the correct one.'),
        'saving' => __('Testing…'),
        'confirmDelete' => __('Delete certificate “:name” from the server? This cannot be undone (you can issue a new one any time).'),
        'deleting' => __('Deleting…'),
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
                {{ __('Read live from each server’s NGINX and the certificates it serves. Issue, renew or delete SSL certificates with one click.') }}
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
                    <p class="text-[11px] text-slate-500">
                        {{ __('SSH user') }} <span class="font-mono text-slate-400">{{ $server->ssh_user }}</span>
                        @if ($server->ssh_user !== 'root')
                            · {{ __('sudo') }}:
                            @if (filled($server->sudo_password))
                                <span class="text-emerald-400">{{ __('password saved') }}</span>
                            @else
                                <span>{{ __('passwordless, or not set') }}</span>
                            @endif
                            @if ($manage)
                                · <button type="button" class="text-sky-400 hover:text-sky-300" data-toggle-sudo>{{ filled($server->sudo_password) ? __('Change') : __('Set sudo password') }}</button>
                            @endif
                        @endif
                    </p>
                    @if ($manage && $server->ssh_user !== 'root')
                        <form class="mt-2 hidden flex flex-wrap items-center gap-2" data-sudo-form data-url="{{ route('servers.sudo-password', $server) }}" onsubmit="return false">
                            <input type="password" autocomplete="off" placeholder="{{ __('Sudo password for :user', ['user' => $server->ssh_user]) }}"
                                   class="{{ $input }} w-56" data-sudo-input>
                            <button type="submit" class="{{ $btnPrimary }}" data-sudo-save>{{ __('Save & test') }}</button>
                            @if (filled($server->sudo_password))
                                <button type="button" class="{{ $btnGhost }}" data-sudo-clear>{{ __('Remove') }}</button>
                            @endif
                            <span class="w-full text-[11px] text-slate-500" data-sudo-msg>{{ __('Only needed if this user’s sudo asks for a password. Tested on the server first, then stored encrypted.') }}</span>
                        </form>
                    @endif
                </div>
                @if ($manage)
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="{{ $btnPrimary }}" data-toggle-add>{{ __('+ Add domain & SSL') }}</button>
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
                        <button type="button" class="{{ $btnPrimary }}" data-add-submit>{{ __('Add domain & issue SSL') }}</button>
                        <button type="button" class="{{ $btnGhost }} hidden" data-add-force>{{ __('Issue anyway') }}</button>
                    </div>
                    <div class="hidden rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-200" data-add-error></div>
                </form>
            @endif

            @if ($g['domains']->isEmpty() && $g['pending']->isEmpty())
                <p class="px-4 py-6 text-center text-xs text-slate-500">
                    {{ $server->domains_scanned_at ? __('No domains found in this server’s NGINX configuration. Use “Add domain & SSL” to set one up.') : __('Reading this server’s NGINX…') }}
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
                                @if ($d->ssl_steps)
                                    <button type="button" data-action="details" class="text-[11px] text-sky-400 hover:text-sky-300">
                                        {{ $state === 'issuing' ? __('View progress') : __('Details') }}
                                    </button>
                                @endif
                                @if ($manage)
                                    <span data-actions class="{{ $state === 'issuing' ? 'hidden' : '' }}">
                                        @if (in_array($state, ['http', 'failed', 'mismatch'], true))
                                            <button type="button" data-action="enable" class="{{ $btnPrimary }}">{{ $state === 'failed' ? __('Retry SSL') : __('Issue SSL') }}</button>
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
                                    {{ __('Issue SSL') }}
                                </button>
                            @elseif ($h['action'])
                                <a href="{{ $h['url'] }}" class="{{ $btnGhost }}">{{ $h['action'] }}</a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            {{-- certbot certificates: list + delete unused --}}
            <details class="border-t border-slate-800" @if ($server->certificates->where('in_use', false)->isNotEmpty()) open @endif>
                <summary class="cursor-pointer px-4 py-2.5 text-xs text-slate-400 hover:text-slate-200">
                    {{ __('Certificates on this server') }}
                    @if ($server->certificates_listed)
                        <span class="text-slate-500">({{ $server->certificates->count() }}{{ $server->certificates->where('in_use', false)->isNotEmpty() ? ', '.__(':n unused', ['n' => $server->certificates->where('in_use', false)->count()]) : '' }})</span>
                    @endif
                </summary>
                @if (! $server->certificates_listed)
                    <p class="px-4 pb-3 text-[11px] text-slate-500">
                        {{ __('certbot’s certificate list needs root. Save the sudo password for this server (or connect as root), then rescan.') }}
                    </p>
                @elseif ($server->certificates->isEmpty())
                    <p class="px-4 pb-3 text-[11px] text-slate-500">{{ __('No certbot certificates on this server.') }}</p>
                @else
                    <ul class="divide-y divide-slate-800/60 border-t border-slate-800/60">
                        @foreach ($server->certificates as $cert)
                            <li class="px-4 py-2.5" data-cert-row>
                                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-4">
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate font-mono text-xs text-slate-200">{{ $cert->name }}</p>
                                        <p class="mt-0.5 truncate text-[11px] text-slate-500">
                                            {{ implode(', ', (array) $cert->domains) }}
                                            @if ($cert->expires_at) · {{ $cert->expired() ? __('expired') : __('valid until') }} {{ $cert->expires_at->toDateString() }}@endif
                                            @if ($cert->in_use) · {{ __('used by') }} <span class="font-mono">{{ implode(', ', (array) $cert->used_by) }}</span>@endif
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-3 sm:justify-end">
                                        @if ($cert->in_use)
                                            <span class="inline-flex rounded-full border px-2 py-0.5 text-[11px] {{ \App\Support\HttpsState::badgeClass($cert->expired() ? 'red' : 'emerald') }}">{{ __('In use') }}</span>
                                        @else
                                            <span class="inline-flex rounded-full border px-2 py-0.5 text-[11px] {{ \App\Support\HttpsState::badgeClass('slate') }}">{{ __('Unused') }}</span>
                                            @if ($manage)
                                                <button type="button" class="rounded-lg border border-red-500/40 px-3 py-1.5 text-xs text-red-300 hover:bg-red-500/10 disabled:opacity-50"
                                                        data-cert-delete data-url="{{ route('server-certificates.destroy', $cert) }}" data-name="{{ $cert->name }}">
                                                    {{ __('Delete') }}
                                                </button>
                                            @endif
                                        @endif
                                    </div>
                                </div>
                                <div class="hidden mt-2 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-xs text-red-200 whitespace-pre-wrap" data-cert-error></div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </details>
        </section>
    @endforeach
</div>

@include('domains.partials.ssl-modal')

<script>
(function () {
    const T = {!! json_encode($jsStrings, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!};
    const page = document.getElementById('domains-page');
    if (!page || !window.axios) return;
    const errorFrom = (e) => {
        const d = e.response?.data || {};
        if (d.errors) return Object.values(d.errors).flat().join(' ');
        return d.message || e.message;
    };
    const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; };

    // ── Progress modal ──────────────────────────────────────────────────────
    const modal = document.getElementById('ssl-modal');
    const M = (sel) => modal.querySelector(sel);
    let current = null;   // { statusUrl, retry: () => Promise }
    let pollTimer = null;
    let tickTimer = null;
    let lastData = null;
    let skewMs = 0;       // server clock − browser clock
    let changed = false;  // reload the page on close when something changed

    const icons = {
        pending: ['○', 'text-slate-600'],
        running: ['', 'text-sky-300'],
        done: ['✓', 'text-emerald-400'],
        warning: ['!', 'text-amber-300'],
        failed: ['✗', 'text-red-400'],
        skipped: ['–', 'text-slate-600'],
    };

    function elapsed(fromIso, toIso) {
        if (!fromIso) return '';
        const end = toIso ? new Date(toIso).getTime() : Date.now() + skewMs;
        const s = Math.max(0, Math.round((end - new Date(fromIso).getTime()) / 1000));
        return s >= 60 ? `${Math.floor(s / 60)}m ${s % 60}s` : `${s}s`;
    }

    function renderModal(d) {
        lastData = d;
        if (d.now) skewMs = new Date(d.now).getTime() - Date.now();
        M('[data-ssl-host]').textContent = d.hostname || '';

        const list = M('[data-ssl-steps]');
        list.innerHTML = '';
        const steps = d.steps || [];
        steps.forEach((st) => {
            const [label, help] = T.steps[st.key] || [st.key, ''];
            const [icon, tone] = icons[st.status] || icons.pending;
            const li = el('li', 'rounded-lg border px-3 py-2.5 ' + (
                st.status === 'running' ? 'border-sky-500/40 bg-sky-500/5'
                : st.status === 'failed' ? 'border-red-500/40 bg-red-500/5'
                : st.status === 'warning' ? 'border-amber-500/30 bg-amber-500/5'
                : 'border-slate-800 bg-slate-950/40'));
            const head = el('div', 'flex items-center gap-3');
            const badge = el('span', 'flex h-5 w-5 shrink-0 items-center justify-center text-sm font-bold ' + tone, icon);
            if (st.status === 'running') {
                badge.appendChild(el('span', 'h-3.5 w-3.5 animate-spin rounded-full border-2 border-sky-400 border-t-transparent'));
            }
            const text = el('div', 'min-w-0 flex-1');
            text.appendChild(el('p', 'text-xs font-medium ' + (st.status === 'pending' || st.status === 'skipped' ? 'text-slate-500' : 'text-slate-200'), label));
            text.appendChild(el('p', 'text-[11px] text-slate-500', help));
            const meta = el('span', 'shrink-0 text-[11px] ' + tone, (T.stepStatus[st.status] || st.status)
                + (st.started_at ? ' · ' + elapsed(st.started_at, st.finished_at) : ''));
            meta.dataset.timer = st.status === 'running' ? st.started_at : '';
            head.append(badge, text, meta);
            li.appendChild(head);

            if (st.error) {
                li.appendChild(el('p', 'mt-2 text-xs ' + (st.status === 'failed' ? 'text-red-200' : 'text-amber-200'), st.error));
            }
            if (st.output) {
                const det = el('details', 'mt-2');
                if (st.status === 'failed' || st.status === 'warning') det.open = true;
                det.appendChild(el('summary', 'cursor-pointer text-[11px] text-slate-500 hover:text-slate-300', T.showOutput));
                det.appendChild(el('pre', 'mt-1 max-h-56 overflow-auto rounded border border-slate-800 bg-slate-950 p-2 font-mono text-[11px] text-slate-400 whitespace-pre-wrap', st.output));
                li.appendChild(det);
            }
            list.appendChild(li);
        });

        const banner = M('[data-ssl-banner]');
        const failedStep = steps.find((x) => x.status === 'failed');
        const running = d.state === 'issuing';
        banner.classList.remove('hidden');
        if (running) {
            banner.className = 'rounded-lg border border-sky-500/30 bg-sky-500/10 px-3 py-2.5 text-sm text-sky-200';
            banner.textContent = T.bannerRunning;
        } else if (failedStep || d.state === 'failed') {
            banner.className = 'rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2.5 text-sm text-red-200';
            const name = failedStep ? (T.steps[failedStep.key] || [failedStep.key])[0] : '';
            // The sudo prompt below explains itself; keep the banner to where it stopped.
            const sudoPrompted = failedStep && ['sudo_password_needed', 'sudo_password_wrong'].includes(failedStep.code) && d.sudo_url;
            banner.textContent = (name ? T.bannerFailed.replace(':step', name) : '') + (sudoPrompted ? '' : ' ' + (d.error || ''));
        } else {
            banner.className = 'rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2.5 text-sm text-emerald-200';
            banner.textContent = T.bannerDone;
        }

        // Nothing started 20s after clicking → the job is probably not being picked up.
        const started = steps.some((x) => x.status !== 'pending');
        const waitedS = d.started_at ? (Date.now() + skewMs - new Date(d.started_at).getTime()) / 1000 : 0;
        M('[data-ssl-hint]').textContent = running && !started && waitedS > 20 ? T.waitingWorker : '';

        const sudoCodes = ['sudo_password_needed', 'sudo_password_wrong'];
        const needsSudo = !running && failedStep && sudoCodes.includes(failedStep.code) && d.sudo_url;
        M('[data-ssl-sudo]').classList.toggle('hidden', !needsSudo);
        if (needsSudo) {
            M('[data-ssl-sudo-text]').textContent = (failedStep.code === 'sudo_password_wrong' ? T.sudoWrong : T.sudoPrompt).replace(':user', d.ssh_user || '');
        }
        M('[data-ssl-bg-note]').classList.toggle('hidden', !running);
        const open = M('[data-ssl-open]');
        open.href = d.url || '#';
        open.classList.toggle('hidden', running || !!failedStep || d.state !== 'active');
        M('[data-ssl-retry]').classList.toggle('hidden', running || !(failedStep || d.state === 'failed') || !current?.retry);
    }

    function stopPolling() { clearTimeout(pollTimer); clearInterval(tickTimer); }

    async function poll() {
        clearTimeout(pollTimer);
        try {
            const { data } = await axios.get(current.statusUrl);
            renderModal(data);
            if (data.state === 'issuing') pollTimer = setTimeout(poll, 2000);
            else changed = true;
        } catch { pollTimer = setTimeout(poll, 4000); }
    }

    function openModal(statusUrl, initial, retry) {
        current = { statusUrl, retry };
        modal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        if (initial) renderModal(initial);
        stopPolling();
        poll();
        // Keep the running step's timer moving between polls.
        tickTimer = setInterval(() => {
            modal.querySelectorAll('[data-timer]').forEach((n) => {
                if (n.dataset.timer) n.textContent = T.stepStatus.running + ' · ' + elapsed(n.dataset.timer, null);
            });
            if (lastData) {
                const started = (lastData.steps || []).some((x) => x.status !== 'pending');
                const waitedS = lastData.started_at ? (Date.now() + skewMs - new Date(lastData.started_at).getTime()) / 1000 : 0;
                if (lastData.state === 'issuing' && !started && waitedS > 20) M('[data-ssl-hint]').textContent = T.waitingWorker;
            }
        }, 1000);
    }

    function closeModal() {
        modal.classList.add('hidden');
        document.body.style.overflow = '';
        stopPolling();
        if (changed) window.location.reload();
    }

    modal.querySelectorAll('[data-ssl-close]').forEach((b) => b.addEventListener('click', closeModal));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.classList.contains('hidden')) closeModal(); });
    M('[data-ssl-sudo-save]').addEventListener('click', async () => {
        const input = M('[data-ssl-sudo-input]');
        const msg = M('[data-ssl-sudo-msg]');
        const btn = M('[data-ssl-sudo-save]');
        if (!lastData?.sudo_url || !input.value) return input.focus();
        btn.disabled = true;
        const label = btn.textContent;
        btn.textContent = T.saving;
        try {
            const { data } = await axios.put(lastData.sudo_url, { password: input.value });
            input.value = '';
            msg.textContent = data.message;
            msg.className = 'text-[11px] text-emerald-300';
            if (current?.retry) { renderModal(await current.retry()); changed = true; poll(); }
        } catch (e) {
            msg.textContent = errorFrom(e);
            msg.className = 'text-[11px] text-red-300';
        } finally {
            btn.disabled = false;
            btn.textContent = label;
        }
    });

    M('[data-ssl-retry]').addEventListener('click', async () => {
        if (!current?.retry) return;
        try { renderModal(await current.retry()); changed = true; poll(); }
        catch (e) { M('[data-ssl-banner]').textContent = errorFrom(e); }
    });

    // ── Row actions: Issue SSL / Renew / Details ────────────────────────────
    page.addEventListener('click', async (ev) => {
        const btn = ev.target.closest('[data-action]');
        if (!btn) return;
        const row = btn.closest('[data-domain-row]');
        const action = btn.dataset.action;
        const statusUrl = row.dataset.statusUrl;

        if (action === 'details') return openModal(statusUrl, null, async () => (await axios.post(row.dataset.enableUrl)).data);
        if (action === 'renew' && row.dataset.state === 'active' && !confirm(T.confirmRenew)) return;

        const url = action === 'renew' ? row.dataset.renewUrl : row.dataset.enableUrl;
        btn.disabled = true;
        try {
            const { data } = await axios.post(url);
            changed = true;
            openModal(statusUrl, data, async () => (await axios.post(url)).data);
        } catch (e) {
            const err = row.querySelector('[data-error]');
            err.textContent = errorFrom(e);
            err.classList.remove('hidden');
            if (e.response?.status === 409) openModal(statusUrl, null, null); // already running: show it
        } finally {
            btn.disabled = false;
        }
    });

    // Rows already running when the page loads: reopen nothing, but keep their badge fresh.
    document.querySelectorAll('[data-domain-row][data-state="issuing"]').forEach((row) => {
        const tick = async () => {
            try {
                const { data } = await axios.get(row.dataset.statusUrl);
                if (data.state === 'issuing') return setTimeout(tick, 4000);
                if (modal.classList.contains('hidden')) window.location.reload();
            } catch { setTimeout(tick, 6000); }
        };
        setTimeout(tick, 4000);
    });

    // ── Add domain & issue SSL ──────────────────────────────────────────────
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
                const { data } = await axios.post(form.dataset.url, body);
                changed = true;
                openModal(data.status_url, data, async () => (await axios.post(form.dataset.url, { ...body, force: 1 })).data);
            } catch (e) {
                errBox.textContent = errorFrom(e);
                errBox.classList.remove('hidden');
                if (e.response?.data?.dns_mismatch) forceBtn.classList.remove('hidden');
            } finally {
                btn.disabled = false;
                btn.textContent = label;
            }
        };
        form.querySelector('[data-add-submit]').addEventListener('click', () => submit(false));
        forceBtn.addEventListener('click', () => submit(true));

        // Project domains not in NGINX yet: fill the form with the project's domain + port and go.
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

    // ── Delete unused certificates ──────────────────────────────────────────
    document.querySelectorAll('[data-cert-delete]').forEach((btn) => btn.addEventListener('click', async () => {
        if (!confirm(T.confirmDelete.replace(':name', btn.dataset.name))) return;
        const row = btn.closest('[data-cert-row]');
        const err = row.querySelector('[data-cert-error]');
        btn.disabled = true;
        const label = btn.textContent;
        btn.textContent = T.deleting;
        try {
            await axios.delete(btn.dataset.url);
            window.location.reload();
        } catch (e) {
            const d = e.response?.data || {};
            err.textContent = (d.message || e.message) + (d.output ? `\n\n${d.output}` : '');
            err.classList.remove('hidden');
            btn.disabled = false;
            btn.textContent = label;
        }
    }));

    // ── Sudo password per server ────────────────────────────────────────────
    document.querySelectorAll('[data-server]').forEach((section) => {
        const form = section.querySelector('[data-sudo-form]');
        if (!form) return;
        section.querySelector('[data-toggle-sudo]')?.addEventListener('click', () => {
            form.classList.toggle('hidden');
            form.querySelector('[data-sudo-input]').focus();
        });
        const msg = form.querySelector('[data-sudo-msg]');
        const send = async (password) => {
            const btn = form.querySelector('[data-sudo-save]');
            btn.disabled = true;
            const label = btn.textContent;
            btn.textContent = T.saving;
            try {
                const { data } = await axios.put(form.dataset.url, { password });
                msg.textContent = data.message;
                msg.className = 'w-full text-[11px] text-emerald-300';
                setTimeout(() => window.location.reload(), 900);
            } catch (e) {
                msg.textContent = errorFrom(e);
                msg.className = 'w-full text-[11px] text-red-300';
            } finally {
                btn.disabled = false;
                btn.textContent = label;
            }
        };
        form.querySelector('[data-sudo-save]').addEventListener('click', () => {
            const v = form.querySelector('[data-sudo-input]').value;
            if (v) send(v);
        });
        form.querySelector('[data-sudo-clear]')?.addEventListener('click', () => send(''));
    });

    // ── Scans ───────────────────────────────────────────────────────────────
    document.querySelectorAll('[data-scan-form] button').forEach((b) => {
        b.closest('form').addEventListener('submit', () => { b.disabled = true; b.textContent = T.scanning; });
    });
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
