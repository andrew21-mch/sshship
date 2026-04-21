@extends('layouts.app')
@section('title', 'Support tickets')

@section('content')
<div class="w-full space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Support tickets</h1>
            <p class="mt-1 text-sm text-slate-400">User-submitted tickets and replies.</p>
        </div>
        <form method="GET" action="{{ route('admin.support-tickets.index') }}" class="flex flex-wrap items-end gap-2 text-xs">
            <div class="flex-1 min-w-56">
                <label class="block text-[11px] font-medium text-slate-500 mb-1">Search</label>
                <input name="q" value="{{ $q ?? '' }}" placeholder="Ticket ID, subject, or user email…"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
            </div>
            <div class="w-40">
                <label class="block text-[11px] font-medium text-slate-500 mb-1">Priority</label>
                <select name="priority" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200">
                    <option value="">Any</option>
                    @foreach(\App\Models\SupportTicket::PRIORITIES as $p)
                        <option value="{{ $p }}" @selected(($priority ?? '') === $p)>{{ ucfirst($p) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-48">
                <label class="block text-[11px] font-medium text-slate-500 mb-1">Assignee</label>
                <select name="assignee" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-200">
                    <option value="">Any</option>
                    <option value="unassigned" @selected(($assignee ?? '') === 'unassigned')>Unassigned</option>
                    @foreach(($admins ?? []) as $a)
                        <option value="{{ $a->id }}" @selected((string) ($assignee ?? '') === (string) $a->id)>{{ $a->email }}</option>
                    @endforeach
                </select>
            </div>
            <label class="flex items-center gap-2 pb-1.5">
                <input type="checkbox" name="needs_reply" value="1" @checked(!empty($needsReply))
                       class="rounded border-slate-700 bg-slate-950 text-emerald-500 focus:ring-emerald-500/30">
                <span class="text-xs text-slate-300">Needs reply</span>
            </label>
            <button class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Filter
            </button>
        </form>
        <div class="flex flex-wrap gap-2 text-xs">
            <a href="{{ route('admin.support-tickets.index') }}"
               class="rounded-lg px-3 py-1.5 font-medium {{ !$filter ? 'bg-emerald-500/20 text-emerald-300' : 'border border-slate-700 text-slate-400 hover:bg-slate-800' }}">All</a>
            <a href="{{ route('admin.support-tickets.index', ['status' => 'open']) }}"
               class="rounded-lg px-3 py-1.5 font-medium {{ $filter === 'open' ? 'bg-emerald-500/20 text-emerald-300' : 'border border-slate-700 text-slate-400 hover:bg-slate-800' }}">Open</a>
            <a href="{{ route('admin.support-tickets.index', ['status' => 'closed']) }}"
               class="rounded-lg px-3 py-1.5 font-medium {{ $filter === 'closed' ? 'bg-emerald-500/20 text-emerald-300' : 'border border-slate-700 text-slate-400 hover:bg-slate-800' }}">Closed</a>
            <a href="{{ route('admin.support-tickets.index', ['status' => 'open', 'needs_reply' => 1]) }}"
               class="rounded-lg px-3 py-1.5 font-medium {{ !empty($needsReply) ? 'bg-amber-500/20 text-amber-200' : 'border border-slate-700 text-slate-400 hover:bg-slate-800' }}">Needs reply</a>
            <a href="{{ route('admin.support-canned.index') }}"
               class="rounded-lg px-3 py-1.5 font-medium border border-slate-700 text-slate-400 hover:bg-slate-800">Canned replies</a>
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
                        <th class="px-6 py-3 text-left hidden lg:table-cell">Priority</th>
                        <th class="px-6 py-3 text-left hidden lg:table-cell">Assignee</th>
                        <th class="px-6 py-3 text-left hidden md:table-cell">Status</th>
                        <th class="px-6 py-3 text-right">Updated</th>
                        <th class="px-6 py-3 text-right">Actions</th>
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
                                @if($t->needsReply())
                                    <span class="ml-2 inline-flex rounded-full border border-amber-500/30 bg-amber-500/10 px-2 py-0.5 text-[10px] font-semibold text-amber-200">Needs reply</span>
                                @endif
                            </td>
                            <td class="px-6 py-3 hidden lg:table-cell">
                                <span class="text-xs font-semibold {{ $t->priority === 'urgent' ? 'text-red-300' : ($t->priority === 'high' ? 'text-amber-200' : 'text-slate-300') }}">
                                    {{ ucfirst($t->priority ?? 'normal') }}
                                </span>
                            </td>
                            <td class="px-6 py-3 hidden lg:table-cell text-xs text-slate-400">
                                {{ $t->assignedTo?->email ?? '—' }}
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
                            <td class="px-6 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex flex-wrap justify-end gap-2">
                                    <a href="{{ route('admin.support-tickets.show', $t) }}"
                                       class="rounded-lg border border-slate-700 bg-slate-800/60 px-3 py-1.5 text-[11px] font-semibold text-slate-200 hover:bg-slate-800 transition-colors">
                                        View
                                    </a>

                                    @php $me = auth()->user(); @endphp
                                    @if($me && $me->is_admin)
                                        @if((int) ($t->assigned_to_user_id ?? 0) !== (int) $me->id)
                                            <form method="POST" action="{{ route('admin.support-tickets.meta', $t) }}">
                                                @csrf
                                                <input type="hidden" name="priority" value="{{ $t->priority ?? 'normal' }}">
                                                <input type="hidden" name="assigned_to_user_id" value="{{ $me->id }}">
                                                <button class="rounded-lg border border-slate-700 bg-slate-800/60 px-3 py-1.5 text-[11px] font-semibold text-slate-200 hover:bg-slate-800 transition-colors">
                                                    Assign to me
                                                </button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('admin.support-tickets.meta', $t) }}">
                                                @csrf
                                                <input type="hidden" name="priority" value="{{ $t->priority ?? 'normal' }}">
                                                <input type="hidden" name="assigned_to_user_id" value="">
                                                <button class="rounded-lg border border-slate-700 bg-slate-800/60 px-3 py-1.5 text-[11px] font-semibold text-slate-200 hover:bg-slate-800 transition-colors">
                                                    Unassign
                                                </button>
                                            </form>
                                        @endif
                                    @endif

                                    @if($t->isOpen())
                                        <form method="POST" action="{{ route('admin.support-tickets.close', $t) }}">
                                            @csrf
                                            <button class="rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-1.5 text-[11px] font-semibold text-red-200 hover:bg-red-500/15 transition-colors">
                                                Close
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('admin.support-tickets.reopen', $t) }}">
                                            @csrf
                                            <button class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-1.5 text-[11px] font-semibold text-emerald-200 hover:bg-emerald-500/15 transition-colors">
                                                Reopen
                                            </button>
                                        </form>
                                    @endif
                                </div>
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
