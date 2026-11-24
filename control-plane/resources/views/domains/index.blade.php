@extends('layouts.app')
@section('title', __('Domains & HTTPS'))

@section('breadcrumb')
    <span class="text-sm text-slate-400">{{ __('Domains & HTTPS') }}</span>
@endsection

@section('content')
<div class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">{{ __('Domains & HTTPS') }}</h1>
            <p class="mt-1 text-sm text-slate-400">
                {{ __('Each domain belongs to a project on a server. Pick one to set up a free HTTPS certificate or renew it.') }}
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

    {{-- How it works --}}
    <ol class="grid gap-2 sm:grid-cols-3 text-xs text-slate-400">
        <li class="rounded-lg border border-slate-800 bg-slate-900/40 px-3 py-2.5">
            <span class="font-semibold text-slate-200">1.</span> {{ __('Point your domain’s A record to the server IP at your DNS provider.') }}
        </li>
        <li class="rounded-lg border border-slate-800 bg-slate-900/40 px-3 py-2.5">
            <span class="font-semibold text-slate-200">2.</span> {{ __('Turn on NGINX for the project, set the domain, and deploy once.') }}
        </li>
        <li class="rounded-lg border border-slate-800 bg-slate-900/40 px-3 py-2.5">
            <span class="font-semibold text-slate-200">3.</span> {{ __('Click “Set up HTTPS”. The certificate renews automatically.') }}
        </li>
    </ol>

    @if ($rows->isEmpty())
        @include('partials.empty-state', [
            'title' => __('No projects yet'),
            'description' => __('Domains are attached to projects. Create a project on one of your servers first.'),
            'icon' => 'M12 21a9 9 0 100-18 9 9 0 000 18zm0 0c2.5-2.5 3.75-5.5 3.75-9S14.5 5.5 12 3m0 18c-2.5-2.5-3.75-5.5-3.75-9S9.5 5.5 12 3M3.5 9h17M3.5 15h17',
            'ctaHref' => route('projects.create'),
            'ctaLabel' => __('Create a project'),
        ])
    @else
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <ul class="divide-y divide-slate-800/60">
                @foreach ($rows as $row)
                    @php
                        $p = $row['project'];
                        $h = $row['https'];
                    @endphp
                    <li class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:gap-4">
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-mono text-sm {{ $h['domain'] ? 'text-slate-100' : 'text-slate-500' }}">
                                {{ $h['domain'] ?? __('no domain') }}
                                @if ($p->ssl_include_www && $h['domain']) <span class="text-xs text-slate-500">+ www</span> @endif
                            </p>
                            <p class="mt-0.5 text-xs text-slate-500 truncate">
                                <a href="{{ route('projects.show', $p) }}" class="hover:text-slate-300">{{ $p->name }}</a>
                                @if ($p->server)
                                    · {{ __('on') }} <a href="{{ route('servers.show', $p->server) }}" class="hover:text-slate-300">{{ $p->server->name }}</a>
                                    <span class="font-mono">({{ $p->server->host }})</span>
                                @endif
                            </p>
                        </div>
                        <div class="flex items-center gap-3 sm:justify-end">
                            <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium {{ \App\Support\HttpsState::badgeClass($h['tone']) }}">
                                {{ $h['label'] }}
                                @if ($h['key'] === 'active' && $p->sslDaysRemaining() !== null)
                                    · {{ __(':days d', ['days' => $p->sslDaysRemaining()]) }}
                                @endif
                            </span>
                            @if ($h['action'])
                                <a href="{{ $h['url'] }}"
                                   class="shrink-0 rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors
                                          {{ in_array($h['key'], ['not_set_up', 'failed', 'expired', 'expiring'], true)
                                              ? 'bg-emerald-500 text-slate-950 hover:bg-emerald-400'
                                              : 'border border-slate-700 text-slate-300 hover:border-slate-500' }}">
                                    {{ $h['action'] }}
                                </a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
@endsection
