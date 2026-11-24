@extends('layouts.auth')

@section('title', 'Set new password')
@section('description', 'Choose a strong new password for your sshship account.')

@section('content')

<div class="space-y-2 mb-8">
    <h1 class="font-display text-4xl font-medium tracking-tight text-slate-50">{{ __('Set a new password') }}</h1>
    <p class="text-sm text-slate-400">{{ __('Choose a strong password for your account.') }}</p>
</div>

<form method="POST" action="{{ route('password.update') }}" class="space-y-5" novalidate>
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">

    <div class="space-y-1.5">
        <label class="block text-xs font-medium text-slate-300" for="email">{{ __('Email address') }}</label>
        <input id="email" name="email" type="email" value="{{ old('email', $email) }}"
               required autofocus autocomplete="email"
               class="w-full rounded-lg border bg-slate-900 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-500 outline-none transition
                      {{ $errors->has('email') ? 'border-red-500 focus:border-red-400 focus:ring-2 focus:ring-red-500/20' : 'border-slate-700 focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20' }}"
               placeholder="you@example.com">
        @error('email')
            <p class="text-xs text-red-400">{{ $message }}</p>
        @enderror
    </div>

    <div class="space-y-1.5">
        <label class="block text-xs font-medium text-slate-300" for="password">{{ __('New password') }}</label>
        <input id="password" name="password" type="password"
               required autocomplete="new-password"
               class="w-full rounded-lg border bg-slate-900 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-500 outline-none transition
                      {{ $errors->has('password') ? 'border-red-500 focus:border-red-400 focus:ring-2 focus:ring-red-500/20' : 'border-slate-700 focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20' }}"
               placeholder="••••••••">
        @error('password')
            <p class="text-xs text-red-400">{{ $message }}</p>
        @enderror
    </div>

    <div class="space-y-1.5">
        <label class="block text-xs font-medium text-slate-300" for="password_confirmation">{{ __('Confirm password') }}</label>
        <input id="password_confirmation" name="password_confirmation" type="password"
               required autocomplete="new-password"
               class="w-full rounded-lg border border-slate-700 bg-slate-900 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-500 outline-none transition focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20"
               placeholder="••••••••">
    </div>

    <button type="submit"
            class="inline-flex w-full items-center justify-center bg-slate-50 px-4 py-3 text-sm font-medium text-slate-950 transition-colors hover:bg-slate-200">
        {{ __('Reset password') }}
    </button>
</form>

@endsection
