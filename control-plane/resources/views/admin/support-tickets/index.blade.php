@extends('layouts.app')
@section('title', 'Support tickets')

@section('content')
<div class="w-full space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Support tickets</h1>
            <p class="mt-1 text-sm text-slate-400">User-submitted tickets and replies.</p>
        </div>
        <div class="flex flex-wrap gap-2 text-xs">
            <a href="{{ route('admin.support-tickets.index') }}"
               class="rounded-lg px-3 py-1.5 font-medium {{ !$filter ? 'bg-emerald-500/20 text-emerald-300' : 'border border-slate-700 text-slate-400 hover:bg-slate-800' }}">All</a>
            <a href="{{ route('admin.support-tickets.index', ['status' => 'open']) }}"
               class="rounded-lg px-3 py-1.5 font-medium {{ $filter === 'open' ? 'bg-emerald-500/20 text-emerald-300' : 'border border-slate-700 text-slate-400 hover:bg-slate-800' }}">Open</a>
            <a href="{{ route('admin.support-tickets.index', ['status' => 'closed']) }}"
               class="rounded-lg px-3 py-1.5 font-medium {{ $filter === 'closed' ? 'bg-emerald-500/20 text-emerald-300' : 'border border-slate-700 text-slate-400 hover:bg-slate-800' }}">Closed</a>
        </div>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        @if($tickets->isEmpty())
            <div class="px-6 py-12 text-center text-sm text-slate-500">No tickets.</div>
        @else
            <table class="w-full text-sm">
                <thead class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-800 bg-slate-800/40">
                    <tr>
                        <th class="px-6 py-3 text-left">ID</th>
                        <th class="px-6 py-3 text-left">User</th>
                        <th class="px-6 py-3 text-left">Subject</th>
                        <th class="px-6 py-3 text-left hidden md:table-cell">Status</th>
                        <th class="px-6 py-3 text-right">Updated</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/40">
                    @foreach($tickets as $t)
                        <tr class="hover:bg-slate-800/20">
                            <td class="px-6 py-3 font-mono text-xs text-slate-400">#{{ $t->id }}</td>
                            <td class="px-6 py-3">
                                <p class="text-slate-200 text-xs">{{ $t->user?->email }}</p>
                            </td>
                            <td class="px-6 py-3">
                                <a href="{{ route('admin.support-tickets.show', $t) }}" class="text-slate-200 hover:text-emerald-300 font-medium">
                                    {{ \Illuminate\Support\Str::limit($t->subject, 60) }}
                                </a>
                            </td>
                            <td class="px-6 py-3 hidden md:table-cell">
                                @if($t->isOpen())
                                    <span class="text-xs font-semibold text-emerald-400">Open</span>
                                @else
                                    <span class="text-xs text-slate-500">Closed</span>
                                @endif
                            </td>
                            <td class="px-6 py-3 text-right text-xs text-slate-500 whitespace-nowrap">
                                {{ $t->updated_at->diffForHumans() }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="px-6 py-4 border-t border-slate-800">
                {{ $tickets->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
