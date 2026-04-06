@extends('layouts.app')
@section('title', 'Teams')

@section('breadcrumb')
    <span class="text-sm text-slate-400">Teams</span>
@endsection

@section('topbar-actions')
    <a href="{{ route('teams.create') }}" class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
        + New team
    </a>
@endsection

@section('content')
<div class="w-full space-y-5">
    <div>
        <h1 class="text-xl font-semibold text-slate-50">Teams</h1>
        <p class="mt-1 text-sm text-slate-400">Collaborate with others by sharing servers and projects inside a team.</p>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">{{ session('status') }}</div>
    @endif

    <div class="space-y-4">
        @forelse ($teams as $team)
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 flex items-center justify-between">
                <div>
                    <p class="font-medium text-slate-100">{{ $team->name }}</p>
                    <p class="text-xs text-slate-500 mt-0.5">
                        {{ $team->members()->whereNotNull('accepted_at')->count() }} member(s) ·
                        Owner: {{ $team->owner?->name }}
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    @if (auth()->user()->current_team_id !== $team->id)
                        <form method="POST" action="{{ route('teams.switch', $team) }}">
                            @csrf
                            <button type="submit" class="rounded-lg border border-slate-700 px-3 py-1.5 text-xs text-slate-300 hover:bg-slate-800 transition-colors">
                                Switch to
                            </button>
                        </form>
                    @else
                        <span class="inline-flex items-center gap-1 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2 py-0.5 text-[11px] font-medium text-emerald-300">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>Active
                        </span>
                    @endif
                    <a href="{{ route('teams.show', $team) }}" class="rounded-lg border border-slate-700 px-3 py-1.5 text-xs text-slate-300 hover:bg-slate-800 transition-colors">
                        Manage →
                    </a>
                </div>
            </div>
        @empty
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-10 text-center">
                <p class="text-slate-400 text-sm">You're not part of any team yet.</p>
                <a href="{{ route('teams.create') }}" class="mt-3 inline-block text-emerald-400 hover:text-emerald-300 text-sm">Create your first team →</a>
            </div>
        @endforelse
    </div>
</div>
@endsection
