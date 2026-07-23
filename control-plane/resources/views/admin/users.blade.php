@extends('layouts.app')
@section('title', 'Admin – Users')

@section('content')
<div class="w-full space-y-6">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Users</h1>
            <p class="mt-1 text-sm text-slate-400">{{ $users->total() }} total users</p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="text-xs text-slate-500 hover:text-slate-300 transition-colors">← Dashboard</a>
    </div>

    {{-- Filters --}}
    <form method="GET" class="flex flex-wrap gap-3">
        <input type="text" name="q" value="{{ request('q') }}"
               placeholder="Search name or email…"
               class="flex-1 min-w-48 rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-200 placeholder-slate-500 focus:border-emerald-500 focus:outline-none">
        <select name="plan"
                class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-300 focus:border-emerald-500 focus:outline-none">
            <option value="">All plans</option>
            @foreach(['free','starter','pro','business'] as $p)
                <option value="{{ $p }}" @selected(request('plan') === $p)>{{ ucfirst($p) }}</option>
            @endforeach
        </select>
        <button type="submit"
                class="rounded-lg bg-slate-700 px-4 py-2 text-sm font-medium text-slate-200 hover:bg-slate-600 transition-colors">
            Filter
        </button>
        @if(request('q') || request('plan'))
            <a href="{{ route('admin.users') }}" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-400 hover:bg-slate-800 transition-colors">Clear</a>
        @endif
    </form>

    {{-- Table --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="border-b border-slate-800 bg-slate-900/80">
                    <tr>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-slate-400">User</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-slate-400">Plan</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-slate-400 hidden md:table-cell">Servers</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-slate-400 hidden md:table-cell">Projects</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-slate-400 hidden lg:table-cell">Joined</th>
                        <th class="px-5 py-3 text-left text-xs font-semibold text-slate-400">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                    @forelse($users as $u)
                    @php
                        $planBadge = ['free'=>'text-slate-400 border-slate-700','starter'=>'text-blue-300 border-blue-700','pro'=>'text-emerald-300 border-emerald-700','business'=>'text-purple-300 border-purple-700'];
                        $plan = $u->effective_plan ?? ($u->plan ?? 'free');
                        $badge = $planBadge[$plan] ?? $planBadge['free'];
                    @endphp
                    <tr class="hover:bg-slate-800/30 transition-colors">
                        <td class="px-5 py-3">
                            <div class="flex items-center gap-3">
                                <div class="h-8 w-8 rounded-full bg-slate-700 flex items-center justify-center text-xs font-semibold text-slate-300 shrink-0">
                                    {{ strtoupper(substr($u->name, 0, 1)) }}
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs font-medium text-slate-200 truncate flex items-center gap-1.5">
                                        {{ $u->name }}
                                        @if($u->is_admin)
                                            <span class="rounded px-1.5 py-0.5 text-[9px] font-bold uppercase bg-amber-500/20 text-amber-300">Admin</span>
                                        @endif
                                    </p>
                                    <p class="text-[11px] text-slate-500 truncate">{{ $u->email }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-5 py-3">
                            <span class="rounded border {{ $badge }} px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider">
                                {{ ucfirst($plan) }}
                            </span>
                        </td>
                        <td class="px-5 py-3 text-xs text-slate-400 hidden md:table-cell">{{ $u->servers_count }}</td>
                        <td class="px-5 py-3 text-xs text-slate-400 hidden md:table-cell">{{ $u->projects_count }}</td>
                        <td class="px-5 py-3 text-xs text-slate-500 hidden lg:table-cell">{{ $u->created_at->format('M j, Y') }}</td>
                        <td class="px-5 py-3">
                            <a href="{{ route('admin.users.show', $u) }}"
                               class="text-xs text-emerald-400 hover:text-emerald-300 transition-colors">
                                Manage →
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-5 py-10 text-center text-sm text-slate-500">No users found.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{ $users->links() }}

</div>
@endsection
