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
    ];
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
        <section class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 px-4 py-3">
                <div class="min-w-0">
                    <a href="{{ route('servers.show', $server) }}" class="text-sm font-semibold text-slate-100 hover:text-white">{{ $server->name }}</a>
                    <span class="ml-1 font-mono text-xs text-slate-500">{{ $server->host }}</span>
                    <p class="text-[11px] text-slate-500">
                        @if ($server->domains_scanned_at)
                            {{ __('Scanned :when', ['when' => $server->domains_scanned_at->diffForHumans()]) }}
                        @else
                            {{ __('Not scanned yet — scanning in the background, or scan now.') }}
                        @endif
                        @if ($server->domains_scan_error)
                            · <span class="text-red-300">{{ $server->domains_scan_error }}</span>
                        @endif
                    </p>
                </div>
                @if ($manage)
                <form method="POST" action="{{ route('servers.domains.scan', $server) }}" data-scan-form>
                    @csrf
                    <button type="submit" class="rounded-lg border border-slate-700 px-3 py-1.5 text-xs text-slate-300 hover:border-slate-500">
                        {{ __('Scan server') }}
                    </button>
                </form>
                @endif
            </header>

            @if ($g['domains']->isEmpty() && $g['pending']->isEmpty())
                <p class="px-4 py-6 text-center text-xs text-slate-500">
                    {{ $server->domains_scanned_at ? __('No domains found in this server’s NGINX configuration.') : __('Scan this server to load its domains.') }}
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
                                    <span class="font-mono">{{ $d->nginx_file }}</span>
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
                                    <span data-actions>
                                        @if (in_array($state, ['http', 'failed', 'mismatch'], true))
                                            <button type="button" data-action="enable" class="rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400">{{ $state === 'failed' ? __('Retry') : __('Enable HTTPS') }}</button>
                                        @elseif (in_array($state, ['expired', 'expiring'], true))
                                            <button type="button" data-action="renew" class="rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400">{{ __('Renew') }}</button>
                                        @elseif ($state === 'active')
                                            <button type="button" data-action="renew" class="rounded-lg border border-slate-700 px-3 py-1.5 text-xs text-slate-300 hover:border-slate-500">{{ __('Renew now') }}</button>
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
                            @if ($h['action'])
                                <a href="{{ $h['url'] }}" class="rounded-lg border border-slate-700 px-3 py-1.5 text-xs text-slate-300 hover:border-slate-500">{{ $h['action'] }}</a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    <p class="text-[11px] text-slate-500">
        {{ __('To add a new domain: point its A record to the server, add it to a project with NGINX on (or create an NGINX site on the server), deploy, then scan.') }}
    </p>
</div>

<script>
(function () {
    const T = {!! json_encode($jsStrings, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!};
    const tones = {
        active: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300',
        expiring: 'border-amber-500/30 bg-amber-500/10 text-amber-300',
        http: 'border-amber-500/30 bg-amber-500/10 text-amber-300',
        issuing: 'border-sky-500/30 bg-sky-500/10 text-sky-300',
        failed: 'border-red-500/30 bg-red-500/10 text-red-300',
        expired: 'border-red-500/30 bg-red-500/10 text-red-300',
        mismatch: 'border-red-500/30 bg-red-500/10 text-red-300',
    };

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
        const actions = row.querySelector('[data-actions]');
        if (actions) actions.classList.toggle('hidden', d.state === 'issuing');
        if (d.state === 'active') {
            const detail = row.querySelector('[data-detail]');
            const note = d.verified_public ? ` · ${T.verified}` : '';
            if (detail && d.expires_at && !detail.textContent.includes(d.expires_at)) {
                detail.append(` · ${d.issuer || ''} ${T.until} ${d.expires_at}${note}`);
            }
        }
    }

    function poll(row) {
        setTimeout(async () => {
            try {
                const { data } = await axios.get(row.dataset.statusUrl);
                render(row, data);
                if (data.state === 'issuing') poll(row);
            } catch { poll(row); }
        }, 3000);
    }

    document.getElementById('domains-page')?.addEventListener('click', async (ev) => {
        const btn = ev.target.closest('[data-action]');
        if (!btn) return;
        const row = btn.closest('[data-domain-row]');
        const action = btn.dataset.action;
        if (action === 'renew' && row.dataset.state === 'active' && !confirm(T.confirmRenew)) return;
        try {
            const { data } = await axios.post(action === 'renew' ? row.dataset.renewUrl : row.dataset.enableUrl);
            render(row, data);
            poll(row);
        } catch (e) {
            const err = row.querySelector('[data-error]');
            err.textContent = e.response?.data?.message || e.message;
            err.classList.remove('hidden');
        }
    });

    document.querySelectorAll('[data-scan-form] button').forEach((b) => {
        b.closest('form').addEventListener('submit', () => { b.disabled = true; b.textContent = T.scanning; });
    });

    document.querySelectorAll('[data-domain-row][data-state="issuing"]').forEach(poll);
})();
</script>
@endsection
