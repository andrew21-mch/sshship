@extends('layouts.auth')

@section('title', 'Verify your email')
@section('description', 'Please verify your email address before accessing sshship.')

@section('content')

<div class="mb-8 space-y-2">
    <h1 class="font-display text-4xl font-medium tracking-tight text-slate-50">{{ __('Check your email') }}</h1>
    <p class="text-sm text-slate-400 max-w-xs mx-auto">
        {{ __('We\'ve sent a verification link to your email address. Click the link to activate your account.') }}
    </p>
</div>

@if (session('status') === 'verification-link-sent')
    <div class="mb-5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300 text-center">
        {{ __('A new verification link has been sent to your email address.') }}
    </div>
@endif

<form method="POST" action="{{ route('verification.send') }}">
    @csrf
    <button type="submit"
            class="inline-flex w-full items-center justify-center border border-slate-700 px-4 py-3 text-sm font-medium text-slate-200 transition-colors hover:border-slate-500">
        {{ __('Resend verification email') }}
    </button>
</form>

<form method="POST" action="{{ route('logout') }}" class="mt-3">
    @csrf
    <button type="submit" class="w-full text-center text-sm text-slate-500 hover:text-slate-400 transition-colors">
        {{ __('Sign out and use a different account') }}
    </button>
</form>

@endsection
