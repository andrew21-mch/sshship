@extends('layouts.auth')

@section('title', 'Sign in with SSO')
@section('description', 'Sign in to your workspace with enterprise single sign-on.')

@section('content')

<div class="space-y-2 mb-8">
    <h1 class="font-display text-4xl font-medium tracking-tight text-slate-50">Sign in with SSO</h1>
    <p class="text-sm text-slate-400">Use your work email or workspace slug to continue to your identity provider.</p>
</div>

@if (session('status'))
    <div class="mb-5 rounded-lg border border-sky-500/30 bg-sky-500/10 px-4 py-3 text-sm text-sky-200">
        {{ session('status') }}
    </div>
@endif

<form method="POST" action="{{ route('sso.start') }}" class="space-y-5" novalidate>
    @csrf

    <div class="space-y-1.5">
        <label class="block text-xs font-medium text-slate-300" for="email">Work email</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}"
               autocomplete="email" autofocus
               class="w-full rounded-lg border bg-slate-900 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-500 outline-none transition
                      {{ $errors->has('email') ? 'border-red-500 focus:border-red-400 focus:ring-2 focus:ring-red-500/20' : 'border-slate-700 focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20' }}"
               placeholder="you@company.com">
        @error('email')
            <p class="text-xs text-red-400">{{ $message }}</p>
        @enderror
    </div>

    <div class="flex items-center gap-3">
        <span class="h-px flex-1 bg-slate-800"></span>
        <span class="text-[11px] text-slate-500">or workspace slug</span>
        <span class="h-px flex-1 bg-slate-800"></span>
    </div>

    <div class="space-y-1.5">
        <label class="block text-xs font-medium text-slate-300" for="workspace">Workspace slug</label>
        <input id="workspace" name="workspace" type="text" value="{{ old('workspace') }}"
               autocomplete="organization"
               class="w-full rounded-lg border bg-slate-900 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-500 outline-none transition font-mono
                      {{ $errors->has('workspace') ? 'border-red-500 focus:border-red-400 focus:ring-2 focus:ring-red-500/20' : 'border-slate-700 focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20' }}"
               placeholder="acme">
        @error('workspace')
            <p class="text-xs text-red-400">{{ $message }}</p>
        @enderror
        <p class="text-[11px] text-slate-500">Required when multiple workspaces share your email domain.</p>
    </div>

    <button type="submit" class="inline-flex w-full items-center justify-center bg-slate-50 px-4 py-3 text-sm font-medium text-slate-950 transition-colors hover:bg-slate-200">
        Continue to identity provider
    </button>
</form>

<p class="mt-6 text-center text-sm text-slate-400">
    Prefer password or Google/GitHub?
    <a href="{{ route('login') }}" class="font-medium text-emerald-400 hover:text-emerald-300 transition-colors">
        Back to sign in
    </a>
</p>

@endsection
