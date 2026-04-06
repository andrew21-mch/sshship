@extends('layouts.auth')

@section('title', 'Reset password')
@section('description', 'Enter your email address and we will send you a password reset link.')

@section('content')

<div class="space-y-2 mb-8">
    <h1 class="text-2xl font-bold text-slate-50">Forgot password?</h1>
    <p class="text-sm text-slate-400">Enter your email and we'll send a reset link.</p>
</div>

@if (session('status'))
    <div class="mb-5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
        {{ session('status') }}
    </div>
@endif

<form method="POST" action="{{ route('password.email') }}" class="space-y-5" novalidate>
    @csrf

    <div class="space-y-1.5">
        <label class="block text-xs font-medium text-slate-300" for="email">Email address</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}"
               required autofocus autocomplete="email"
               class="w-full rounded-lg border bg-slate-900 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-500 outline-none transition
                      {{ $errors->has('email') ? 'border-red-500 focus:border-red-400 focus:ring-2 focus:ring-red-500/20' : 'border-slate-700 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20' }}"
               placeholder="you@example.com">
        @error('email')
            <p class="text-xs text-red-400">{{ $message }}</p>
        @enderror
    </div>

    <button type="submit"
            class="w-full rounded-lg bg-emerald-500 px-4 py-2.5 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 focus:ring-offset-slate-950">
        Send reset link
    </button>
</form>

<p class="mt-6 text-center text-sm text-slate-400">
    Remember your password?
    <a href="{{ route('login') }}" class="font-medium text-emerald-400 hover:text-emerald-300 transition-colors">Sign in</a>
</p>

@endsection
