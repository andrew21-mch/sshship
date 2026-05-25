@extends('layouts.app')

@section('title', $title)

@section('breadcrumb')
    <a href="{{ route('teams.index') }}" class="text-sm text-slate-500 hover:text-slate-300">Teams</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-400">Join workspace</span>
@endsection

@section('content')
<div class="mx-auto max-w-2xl space-y-6">
    <div class="rounded-2xl border border-slate-800 bg-slate-900/60 p-6 space-y-5">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Join {{ $team->name }}</h1>
            <p class="mt-1 text-sm text-slate-400">
                You were invited as
                <span class="font-medium text-slate-200">{{ ucfirst($member->role) }}</span>
                for
                <span class="font-medium text-slate-200">{{ $member->invite_email }}</span>.
            </p>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-950/50 p-4 text-sm text-slate-300 space-y-2">
            <p><span class="text-slate-500">Workspace:</span> {{ $team->name }}</p>
            <p><span class="text-slate-500">Role:</span> {{ ucfirst($member->role) }}</p>
            <p><span class="text-slate-500">Invite expires:</span> {{ $member->invite_expires_at?->toDayDateTimeString() ?? 'Soon' }}</p>
        </div>

        <form method="POST" action="{{ route('teams.invite.accept', $member->invite_token) }}" class="flex items-center gap-3">
            @csrf
            <button type="submit" class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Accept invite
            </button>
            <a href="{{ route('teams.index') }}" class="text-sm text-slate-400 hover:text-slate-200">Cancel</a>
        </form>
    </div>
</div>
@endsection
