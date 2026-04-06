@extends('layouts.auth')

@section('title', 'Verify your email')
@section('description', 'Please verify your email address before accessing StackPilot.')

@section('content')

<div class="space-y-2 mb-8 text-center">
    {{-- Email icon --}}
    <div class="mx-auto mb-5 flex h-16 w-16 items-center justify-center rounded-full bg-emerald-500/10 border border-emerald-500/20">
        <svg class="h-8 w-8 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75"/>
        </svg>
    </div>
    <h1 class="text-2xl font-bold text-slate-50">Check your email</h1>
    <p class="text-sm text-slate-400 max-w-xs mx-auto">
        We've sent a verification link to your email address. Click the link to activate your account.
    </p>
</div>

@if (session('status') === 'verification-link-sent')
    <div class="mb-5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300 text-center">
        A new verification link has been sent to your email address.
    </div>
@endif

<form method="POST" action="{{ route('verification.send') }}">
    @csrf
    <button type="submit"
            class="w-full rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-sm font-medium text-slate-300 hover:bg-slate-700 transition-colors">
        Resend verification email
    </button>
</form>

<form method="POST" action="{{ route('logout') }}" class="mt-3">
    @csrf
    <button type="submit" class="w-full text-center text-sm text-slate-500 hover:text-slate-400 transition-colors">
        Sign out and use a different account
    </button>
</form>

@endsection
