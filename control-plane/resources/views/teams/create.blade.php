@extends('layouts.app')
@section('title', 'Create team')

@section('breadcrumb')
    <a href="{{ route('teams.index') }}" class="text-sm text-slate-400 hover:text-slate-200">Teams</a>
    <span class="text-slate-600 mx-1">/</span>
    <span class="text-sm text-slate-400">New</span>
@endsection

@section('content')
<div class="max-w-lg mx-auto">
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-5">
        <h1 class="text-lg font-semibold text-slate-50">Create team</h1>
        <form method="POST" action="{{ route('teams.store') }}" class="space-y-4">
            @csrf
            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="name">Team name</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" required autofocus placeholder="Acme Engineering"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                @error('name')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Create team
            </button>
        </form>
    </div>
</div>
@endsection
