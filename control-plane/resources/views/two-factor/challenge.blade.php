@extends('layouts.auth')

@section('title', 'Two-factor verification')
@section('description', 'Enter the code from your authenticator app to finish signing in.')

@section('content')

<div class="space-y-2 mb-8">
    <h1 class="text-2xl font-bold text-slate-50">Two-factor verification</h1>
    <p class="text-sm text-slate-400">Enter the 6-digit code from your authenticator app, or use a recovery code.</p>
</div>

<form method="POST" action="{{ route('two-factor.verify') }}" class="space-y-5" novalidate>
    @csrf

    <div class="space-y-1.5">
        <label class="block text-xs font-medium text-slate-300" for="code">Code</label>
        <input id="code" name="code" type="text" inputmode="numeric"
               maxlength="9" autocomplete="one-time-code"
               autofocus required
               placeholder="000000"
               class="w-full rounded-lg border bg-slate-900 px-3.5 py-2.5 text-2xl font-mono text-slate-50 text-center tracking-[.35em] placeholder-slate-600 outline-none transition
                      {{ $errors->has('code') ? 'border-red-500 focus:border-red-400 focus:ring-2 focus:ring-red-500/20' : 'border-slate-700 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20' }}">
        @error('code')
            <p class="text-xs text-red-400">{{ $message }}</p>
        @enderror
        <p class="text-xs text-slate-500">
            Recovery codes also work here (example: <code class="text-slate-400">ABCD-EFGH</code>).
        </p>
    </div>

    <button type="submit"
            class="w-full rounded-lg bg-emerald-500 px-4 py-2.5 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 focus:ring-offset-slate-950">
        Verify
    </button>
</form>

<p class="mt-6 text-center text-xs text-slate-500">
    <a href="{{ route('login') }}" class="hover:text-slate-400 transition-colors">← Back to login</a>
</p>

@endsection
