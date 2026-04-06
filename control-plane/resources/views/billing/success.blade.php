@extends('layouts.app')
@section('title', 'Subscription Activated')

@section('content')
<div class="max-w-lg mx-auto mt-16 text-center space-y-6">
    <div class="inline-flex h-16 w-16 items-center justify-center rounded-full bg-emerald-500/15 border border-emerald-500/30">
        <svg class="h-8 w-8 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
    </div>

    <div>
        <h1 class="text-2xl font-bold text-slate-50">You're all set!</h1>
        <p class="mt-2 text-slate-400">
            Your subscription is now active. Your plan limits have been updated and all features are unlocked.
        </p>
    </div>

    <div class="flex flex-col sm:flex-row items-center justify-center gap-3">
        <a href="{{ route('dashboard') }}"
           class="rounded-lg bg-emerald-500 px-6 py-2.5 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
            Go to dashboard
        </a>
        <a href="{{ route('billing.index') }}"
           class="rounded-lg border border-slate-700 px-6 py-2.5 text-sm font-medium text-slate-300 hover:bg-slate-800 transition-colors">
            View billing
        </a>
    </div>
</div>
@endsection
