@extends('layouts.app')

@section('title', 'Uptime')
@section('description', 'HTTP and TCP uptime checks with incident history.')

@section('breadcrumb')
    <span class="text-slate-400 text-sm">Uptime</span>
@endsection

@section('topbar-actions')
    <a href="{{ route('uptime.create') }}" class="btn-primary-sm">New check</a>
@endsection

@section('content')
<div class="w-full space-y-6">
    @if (session('status'))
        <div class="panel border-sky-500/25 bg-sky-500/5 px-4 py-3 text-sm text-sky-100">
            {{ session('status') }}
        </div>
    @endif

    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Uptime</h1>
            <p class="mt-1 text-sm text-slate-400 max-w-xl">
                Continuous HTTP/TCP probes from your VPS. Different from post-deploy health URLs on a project.
                Publish selected checks on a <a href="{{ route('status-pages.index') }}" class="text-sky-400 hover:text-sky-300">status page</a>.
            </p>
        </div>
    </div>

    @if ($checks->isEmpty())
        @include('partials.empty-state', [
            'title' => 'No uptime checks yet',
            'description' => 'Watch a URL or TCP port and open incidents when it fails. Attach the check to a server so probes run from that network.',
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
</div>
@endsection
