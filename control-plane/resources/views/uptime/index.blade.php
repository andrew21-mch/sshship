@extends('layouts.app')

@section('title', 'Uptime')
@section('description', 'Probe your endpoints and publish a public status page.')

@section('breadcrumb')
    <span class="text-slate-400 text-sm">Uptime</span>
@endsection

@section('topbar-actions')
    @if(($tab ?? 'checks') === 'pages' && ($canStatusPages ?? false))
        <a href="{{ route('status-pages.create') }}" class="btn-primary-sm">New status page</a>
    @else
        <a href="{{ route('uptime.create') }}" class="btn-primary-sm">New check</a>
    @endif
@endsection

@section('content')
<div class="w-full space-y-6">
    @if (session('status'))
        <div class="panel border-sky-500/25 bg-sky-500/5 px-4 py-3 text-sm text-sky-100">
            {{ session('status') }}
        </div>
    @endif

    <div>
        <h1 class="text-xl font-semibold text-slate-50">Uptime</h1>
        <p class="mt-1 text-sm text-slate-400 max-w-2xl">
            Checks watch your URLs from outside. Public status pages share selected checks with customers or your team.
        </p>
    </div>

    @php $activeTab = $tab ?? 'checks'; @endphp
    <div class="flex flex-wrap items-center gap-1 border-b border-slate-800">
        <a href="{{ route('uptime.index', ['tab' => 'checks']) }}"
           class="px-3 py-2 text-sm border-b-2 -mb-px transition-colors {{ $activeTab === 'checks' ? 'border-sky-500 text-slate-100' : 'border-transparent text-slate-500 hover:text-slate-300' }}">
            Checks
            <span class="ml-1 text-[11px] text-slate-600">{{ $checks->total() }}</span>
        </a>
        @if($canStatusPages ?? false)
            <a href="{{ route('uptime.index', ['tab' => 'pages']) }}"
               class="px-3 py-2 text-sm border-b-2 -mb-px transition-colors {{ $activeTab === 'pages' ? 'border-sky-500 text-slate-100' : 'border-transparent text-slate-500 hover:text-slate-300' }}">
                Public status
                <span class="ml-1 text-[11px] text-slate-600">{{ $pages?->total() ?? 0 }}</span>
            </a>
        @else
            <a href="{{ route('pricing') }}"
               title="Upgrade to unlock public status pages"
               class="px-3 py-2 text-sm border-b-2 -mb-px border-transparent text-slate-600 hover:text-slate-400 transition-colors inline-flex items-center gap-1.5">
                Public status
                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75"/>
                    <rect x="3" y="10.5" width="18" height="11.25" rx="2.25"/>
                </svg>
            </a>
        @endif
    </div>

    @if($activeTab === 'pages' && ($canStatusPages ?? false))
        {{-- Public status pages --}}
        @if(! $pages || $pages->isEmpty())
            @include('partials.empty-state', [
                'title' => 'No public status page yet',
                'description' => 'Pick uptime checks to show, then share a public or private link.',
                'icon' => 'M4.5 12.75l6 6 9-13.5',
                'ctaHref' => route('status-pages.create'),
                'ctaLabel' => 'Create a status page',
                'secondaryHref' => route('uptime.index', ['tab' => 'checks']),
                'secondaryLabel' => 'Manage checks →',
            ])
        @else
            <div class="panel overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-800 bg-slate-900/80">
                        <tr>
                            <th class="px-6 py-3 text-left">Name</th>
                            <th class="px-6 py-3 text-left hidden md:table-cell">Visibility</th>
                            <th class="px-6 py-3 text-left hidden lg:table-cell">Slug</th>
                            <th class="px-6 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/40">
                        @foreach($pages as $p)
                            <tr class="hover:bg-slate-800/20 transition-colors">
                                <td class="px-6 py-3">
                                    <a href="{{ route('status-pages.edit', $p) }}" class="font-medium text-slate-200 hover:text-sky-300 transition-colors">
                                        {{ $p->name }}
                                    </a>
                                    @if($p->description)
                                        <p class="text-xs text-slate-500 mt-0.5">{{ Str::limit((string) $p->description, 120) }}</p>
                                    @endif
                                </td>
                                <td class="px-6 py-3 hidden md:table-cell text-xs text-slate-400">
                                    {{ $p->is_public ? 'Public' : 'Private (token)' }}
                                </td>
                                <td class="px-6 py-3 hidden lg:table-cell text-xs text-slate-400 font-mono">{{ $p->slug }}</td>
                                <td class="px-6 py-3 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <a href="{{ url('/status/'.$p->slug).($p->is_public ? '' : '?token='.$p->access_token) }}"
                                           target="_blank" rel="noopener"
                                           class="btn-secondary-sm">
                                            Open
                                        </a>
                                        <a href="{{ route('status-pages.edit', $p) }}" class="btn-secondary-sm">Edit</a>
                                        <form method="POST" action="{{ route('status-pages.destroy', $p) }}" class="inline"
                                              onsubmit="return confirm('Delete this status page? This cannot be undone.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="rounded-lg border border-red-900/50 bg-red-950/40 px-3 py-1.5 text-xs text-red-300 hover:bg-red-950/70 transition-colors">
                                                Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($pages->hasPages())
                    <div class="px-6 py-4 border-t border-slate-800">
                        {{ $pages->links() }}
                    </div>
                @endif
            </div>
        @endif
    @else
        {{-- Checks --}}
        @if ($checks->isEmpty())
            @include('partials.empty-state', [
                'title' => 'No uptime checks yet',
                'description' => 'Watch a URL or TCP port and open incidents when it fails. Then publish selected checks on a public status page.',
                'icon' => 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z',
                'ctaHref' => route('uptime.create'),
                'ctaLabel' => 'Create a check',
                'secondaryHref' => route('docs').'#uptime',
                'secondaryLabel' => 'How uptime works →',
            ])
        @else
            <div class="panel overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-slate-900/80 border-b border-slate-800 text-left text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-medium text-xs uppercase tracking-wider">Check</th>
                            <th class="px-4 py-3 font-medium text-xs uppercase tracking-wider">Type</th>
                            <th class="px-4 py-3 font-medium text-xs uppercase tracking-wider">Target</th>
                            <th class="px-4 py-3 font-medium text-xs uppercase tracking-wider">Status</th>
                            <th class="px-4 py-3 font-medium text-xs uppercase tracking-wider text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70">
                        @foreach($checks as $c)
                            @php $open = $c->openIncident; @endphp
                            <tr class="hover:bg-slate-800/20 transition-colors">
                                <td class="px-4 py-3 font-medium text-slate-100">
                                    <a href="{{ route('uptime.show', $c) }}" class="hover:text-sky-300 transition-colors">
                                        {{ $c->name }}
                                    </a>
                                    @if(!$c->enabled)
                                        <span class="ml-2 text-[10px] uppercase tracking-wider text-slate-500">Paused</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-slate-300">{{ strtoupper($c->type) }}</td>
                                <td class="px-4 py-3 text-slate-400 font-mono text-xs">
                                    @if($c->type === 'http')
                                        {{ \Illuminate\Support\Str::limit($c->url, 48) }}
                                    @else
                                        {{ $c->host }}:{{ $c->port }}
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if($open)
                                        <span class="inline-flex items-center rounded-full border border-red-500/20 bg-red-500/10 px-2 py-1 text-xs font-semibold text-red-200">Down</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full border border-emerald-500/20 bg-emerald-500/10 px-2 py-1 text-xs font-semibold text-emerald-200">Up</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <a href="{{ route('uptime.show', $c) }}" class="text-xs text-slate-400 hover:text-slate-200 transition-colors">Details</a>
                                        <a href="{{ route('uptime.edit', $c) }}" class="btn-secondary-sm">Edit</a>
                                        <form method="POST" action="{{ route('uptime.destroy', $c) }}" class="inline"
                                              onsubmit="return confirm('Delete this uptime check permanently?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="rounded-lg border border-red-900/50 bg-red-950/40 px-2.5 py-1 text-xs text-red-300 hover:bg-red-950/70 transition-colors">
                                                Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($checks->hasPages())
                <div>{{ $checks->links() }}</div>
            @endif
        @endif
    @endif
</div>
@endsection
