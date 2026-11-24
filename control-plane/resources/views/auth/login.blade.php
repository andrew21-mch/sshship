@extends('layouts.auth')

@section('title', 'Sign in')
@section('description', 'Sign in to sshship to monitor servers, manage projects, and run deployments.')

@section('content')

<div class="space-y-2 mb-8">
    <h1 class="font-display text-4xl font-medium tracking-tight text-slate-50">{{ __('Sign in') }}</h1>
    <p class="text-sm text-slate-400">{{ __('Sign in to monitor servers and ship deploys.') }}</p>
</div>

@if (session('status'))
    <div class="mb-5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
        {{ session('status') }}
    </div>
@endif

<form method="POST" action="{{ route('login') }}" class="space-y-5" novalidate>
    @csrf

    <div class="space-y-2">
        <a href="{{ route('oauth.redirect', ['provider' => 'google']) }}"
           class="w-full inline-flex items-center justify-center gap-2 border border-slate-700 px-4 py-2.5 text-sm font-medium text-slate-100 transition-colors hover:border-slate-500">
            <svg class="h-4 w-4" viewBox="0 0 48 48" aria-hidden="true">
                <path fill="#FFC107" d="M43.611 20.083H42V20H24v8h11.303C33.654 32.657 29.225 36 24 36c-6.627 0-12-5.373-12-12s5.373-12 12-12c3.059 0 5.842 1.154 7.961 3.039l5.657-5.657C34.045 6.053 29.268 4 24 4 12.955 4 4 12.955 4 24s8.955 20 20 20 20-8.955 20-20c0-1.341-.138-2.65-.389-3.917Z"/>
                <path fill="#FF3D00" d="M6.306 14.691 12.88 19.51C14.654 15.108 18.964 12 24 12c3.059 0 5.842 1.154 7.961 3.039l5.657-5.657C34.045 6.053 29.268 4 24 4c-7.682 0-14.362 4.338-17.694 10.691Z"/>
                <path fill="#4CAF50" d="M24 44c5.166 0 9.86-1.977 13.409-5.197l-6.19-5.238C29.211 35.091 26.715 36 24 36c-5.204 0-9.619-3.317-11.283-7.946l-6.525 5.025C9.49 39.556 16.227 44 24 44Z"/>
                <path fill="#1976D2" d="M43.611 20.083H42V20H24v8h11.303a11.96 11.96 0 0 1-4.084 5.565l.003-.002 6.19 5.238C36.971 39.205 44 34 44 24c0-1.341-.138-2.65-.389-3.917Z"/>
            </svg>
            {{ __('Continue with Google') }}
        </a>
        <a href="{{ route('oauth.redirect', ['provider' => 'github']) }}"
           class="w-full inline-flex items-center justify-center gap-2 border border-slate-700 px-4 py-2.5 text-sm font-medium text-slate-100 transition-colors hover:border-slate-500">
            <svg class="h-4 w-4" viewBox="0 0 16 16" aria-hidden="true" fill="currentColor">
                <path d="M8 .2a8 8 0 0 0-2.53 15.59c.4.07.55-.18.55-.38v-1.34c-2.25.49-2.72-1.08-2.72-1.08-.36-.93-.9-1.18-.9-1.18-.74-.5.06-.49.06-.49.82.06 1.25.85 1.25.85.73 1.25 1.9.89 2.37.68.07-.53.29-.89.53-1.1-1.8-.2-3.7-.9-3.7-4a3.1 3.1 0 0 1 .83-2.15c-.08-.2-.36-1.02.08-2.12 0 0 .67-.22 2.2.82a7.5 7.5 0 0 1 4 0c1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.52.57.83 1.3.83 2.15 0 3.1-1.9 3.8-3.72 4 .3.25.56.75.56 1.5v2.22c0 .2.15.45.56.38A8 8 0 0 0 8 .2Z"/>
            </svg>
            {{ __('Continue with GitHub') }}
        </a>
        <a href="{{ route('sso.prompt') }}"
           class="w-full inline-flex items-center justify-center gap-2 border border-slate-700 px-4 py-2.5 text-sm font-medium text-slate-100 transition-colors hover:border-slate-500">
            <svg class="h-4 w-4 text-slate-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
            </svg>
            {{ __('Sign in with SSO') }}
        </a>
        <div class="flex items-center gap-3">
            <span class="h-px flex-1 bg-slate-800"></span>
            <span class="text-[11px] text-slate-500">{{ __('or') }}</span>
            <span class="h-px flex-1 bg-slate-800"></span>
        </div>
    </div>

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

    <div class="space-y-1.5">
        <label class="block text-xs font-medium text-slate-300" for="password">{{ __('Password') }}</label>
        <input id="password" name="password" type="password"
               required autocomplete="current-password"
               class="w-full rounded-lg border bg-slate-900 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-500 outline-none transition
                      {{ $errors->has('password') ? 'border-red-500 focus:border-red-400 focus:ring-2 focus:ring-red-500/20' : 'border-slate-700 focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20' }}"
               placeholder="••••••••">
        @error('password')
            <p class="text-xs text-red-400">{{ $message }}</p>
        @enderror
    </div>

    <div class="flex items-center justify-between">
        <label class="inline-flex cursor-pointer items-center gap-2 text-xs text-slate-400 select-none">
            <input type="checkbox" name="remember" value="1"
                   @checked(old('remember'))
                   class="h-3.5 w-3.5 rounded border-slate-600 bg-slate-900 text-emerald-500 focus:ring-emerald-500/30">
            {{ __('Remember me for 30 days') }}
        </label>
        <a href="{{ route('password.request') }}" class="text-xs text-emerald-400 hover:text-emerald-300 transition-colors">
            {{ __('Forgot password?') }}
        </a>
    </div>

    <button type="submit"
            class="inline-flex w-full items-center justify-center bg-slate-50 px-4 py-3 text-sm font-medium text-slate-950 transition-colors hover:bg-slate-200">
        {{ __('Sign in') }}
    </button>
</form>

<p class="mt-6 text-center text-xs text-slate-500">
    {{ __('By continuing, you agree to our') }}
    <a href="{{ route('terms') }}" class="text-emerald-400 hover:text-emerald-300">{{ __('Terms') }}</a>
    {{ __('and') }}
    <a href="{{ route('privacy') }}" class="text-emerald-400 hover:text-emerald-300">{{ __('Privacy Policy') }}</a>.
</p>

<p class="mt-6 text-center text-sm text-slate-400">
    {{ __('Don\'t have an account?') }}
    <a href="{{ route('register') }}" class="font-medium text-emerald-400 hover:text-emerald-300 transition-colors">
        {{ __('Create one free') }}
    </a>
</p>

@endsection
