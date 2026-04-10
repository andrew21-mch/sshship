@extends('layouts.app')
@section('title', 'Support')

@section('content')
<div class="w-full space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Support tickets</h1>
            <p class="mt-1 text-sm text-slate-500">Open a ticket and we will reply here (and by email when needed).</p>
        </div>
        <a href="{{ route('support.create') }}"
           class="inline-flex justify-center items-center rounded-lg bg-emerald-500 px-4 py-2.5 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
            + New ticket
        </a>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        @if($tickets->isEmpty())
            <div class="px-6 py-12 text-center text-sm text-slate-500">
                No tickets yet.
                <a href="{{ route('support.create') }}" class="text-emerald-400 hover:text-emerald-300 ml-1">Create one →</a>
            </div>
        @else
            <table class="w-full text-sm">
                <thead class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-800 bg-slate-800/40">
                    <tr>
                        <th class="px-6 py-3 text-left">Subject</th>
                        <th class="px-6 py-3 text-left hidden sm:table-cell">Status</th>
                        <th class="px-6 py-3 text-right">Updated</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/40">
                    @foreach($tickets as $t)
                        <tr class="hover:bg-slate-800/20">
                            <td class="px-6 py-3">
                                <a href="{{ route('support.show', $t) }}" class="font-medium text-slate-200 hover:text-emerald-300 transition-colors">
                                    #{{ $t->id }} · {{ $t->subject }}
                                </a>
                            </td>
                            <td class="px-6 py-3 hidden sm:table-cell">
                                @if($t->isOpen())
                                    <span class="text-xs font-semibold text-emerald-400">Open</span>
                                @else
                                    <span class="text-xs font-semibold text-slate-500">Closed</span>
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
