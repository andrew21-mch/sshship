@extends('layouts.auth')

@section('title', 'Reset password')
@section('description', 'Enter your email address and we will send you a password reset link.')

@section('content')

<div class="space-y-2 mb-8">
    <h1 class="font-display text-4xl font-medium tracking-tight text-slate-50">{{ __('Forgot password?') }}</h1>
    <p class="text-sm text-slate-400">{{ __('Enter your email and we\'ll send a reset link.') }}</p>
</div>

@if (session('status'))
    <div class="mb-5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
        {{ session('status') }}
    </div>
@endif

<form method="POST" action="{{ route('password.email') }}" class="space-y-5" novalidate>
    @csrf

    <div class="space-y-1.5">
        <label class="block text-xs font-medium text-slate-300" for="email">{{ __('Email address') }}</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}"
               required autofocus autocomplete="email"
               class="w-full rounded-lg border bg-slate-900 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-500 outline-none transition
                      {{ $errors->has('email') ? 'border-red-500 focus:border-red-400 focus:ring-2 focus:ring-red-500/20' : 'border-slate-700 focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20' }}"
               placeholder="you@example.com">
        @error('email')
            <p class="text-xs text-red-400">{{ $message }}</p>
        @enderror
    </div>

    <button type="submit"
            class="inline-flex w-full items-center justify-center bg-slate-50 px-4 py-3 text-sm font-medium text-slate-950 transition-colors hover:bg-slate-200">
        {{ __('Send reset link') }}
    </button>
</form>

<p class="mt-6 text-center text-sm text-slate-400">
    {{ __('Remember your password?') }}
    <a href="{{ route('login') }}" class="font-medium text-emerald-400 hover:text-emerald-300 transition-colors">{{ __('Sign in') }}</a>
</p>

@endsection
