@extends('layouts.app')

@section('title', 'Uptime')

@section('content')
<div class="max-w-6xl space-y-6">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-500/20 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div>
            <h1 class="text-2xl font-semibold text-slate-100">Uptime</h1>
            <p class="mt-1 text-sm text-slate-400">HTTP and TCP checks with incident history.</p>
        </div>
        <a href="{{ route('uptime.create') }}"
           class="inline-flex items-center rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
            New check →
        </a>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-800 bg-slate-900/60">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-900/80 border-b border-slate-800 text-left text-slate-400">
                <tr>
                    <th class="px-4 py-3 font-medium">Check</th>
                    <th class="px-4 py-3 font-medium">Type</th>
                    <th class="px-4 py-3 font-medium">Target</th>
                    <th class="px-4 py-3 font-medium">Status</th>
                    <th class="px-4 py-3 font-medium text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-800/70">
                @forelse($checks as $c)
                    @php $open = $c->openIncident; @endphp
                    <tr class="hover:bg-slate-900/40">
                        <td class="px-4 py-3 font-medium text-slate-100">
                            <a href="{{ route('uptime.show', $c) }}" class="hover:text-emerald-300 transition-colors">
                                {{ $c->name }}
                            </a>
                            @if(!$c->enabled)
                                <span class="ml-2 text-[10px] uppercase tracking-wider text-slate-500">disabled</span>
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
                                <span class="inline-flex items-center rounded-full border border-red-500/20 bg-red-500/10 px-2 py-1 text-xs font-semibold text-red-200">down</span>
                            @else
                                <span class="inline-flex items-center rounded-full border border-emerald-500/20 bg-emerald-500/10 px-2 py-1 text-xs font-semibold text-emerald-200">ok</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex items-center gap-2">
                                <a href="{{ route('uptime.show', $c) }}" class="text-xs text-slate-400 hover:text-slate-200">Details</a>
                                <a href="{{ route('uptime.edit', $c) }}"
                                   class="rounded border border-slate-700 bg-slate-800 px-2.5 py-1 text-xs text-slate-200 hover:bg-slate-700 transition-colors">
                                    Edit
                                </a>
                                <form method="POST" action="{{ route('uptime.destroy', $c) }}" class="inline"
                                      onsubmit="return confirm('Delete this uptime check permanently?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="rounded border border-red-900/50 bg-red-950/40 px-2.5 py-1 text-xs text-red-300 hover:bg-red-950/70 transition-colors">
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-10 text-center text-sm text-slate-500">No uptime checks yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>
        {{ $checks->links() }}
    </div>
</div>
@endsection

