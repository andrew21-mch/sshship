@extends('layouts.app')
@php
    $isPaid = ($payment && ($payment->status ?? null) === 'paid');
@endphp
@section('title', $isPaid ? 'Subscription Activated' : 'Payment Pending')

@section('content')
<div class="max-w-lg mx-auto mt-16 text-center space-y-6">
    @if($isPaid)
        <div class="inline-flex h-16 w-16 items-center justify-center rounded-full bg-emerald-500/15 border border-emerald-500/30">
            <svg class="h-8 w-8 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
        </div>
    @else
        <div class="inline-flex h-16 w-16 items-center justify-center rounded-full bg-amber-500/10 border border-amber-500/30">
            <svg class="h-8 w-8 text-amber-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zM12 15.75h.007v.008H12v-.008z"/>
            </svg>
        </div>
    @endif

    <div>
        @if($isPaid)
            <h1 class="text-2xl font-bold text-slate-50">You're all set!</h1>
            <p class="mt-2 text-slate-400">
                Your subscription is now active. Your plan limits have been updated and all features are unlocked.
            </p>
        @else
            <h1 class="text-2xl font-bold text-slate-50">Payment pending</h1>
            <p class="mt-2 text-slate-400">
                We’ve requested the payment. Your plan will activate automatically after we receive confirmation (webhook/worker).
            </p>
            @if($payment)
                <p class="mt-3 text-xs text-slate-500">
                    Status: <span class="font-mono text-slate-300">{{ $payment->status }}</span>
                    @if($payment->provider_reference)
                        · Ref: <span class="font-mono text-slate-300">{{ $payment->provider_reference }}</span>
                    @endif
                </p>
            @endif
        @endif
    </div>

    <div class="flex flex-col sm:flex-row items-center justify-center gap-3">
        <a href="{{ route('billing.index') }}"
           class="rounded-lg {{ $isPaid ? 'bg-emerald-500 text-slate-950 hover:bg-emerald-400' : 'bg-amber-500/15 text-amber-200 hover:bg-amber-500/20' }} px-6 py-2.5 text-sm font-semibold transition-colors border {{ $isPaid ? 'border-emerald-500/30' : 'border-amber-500/30' }}">
            {{ $isPaid ? 'View billing' : 'Back to billing' }}
        </a>
        <a href="{{ route('dashboard') }}"
           class="rounded-lg border border-slate-700 px-6 py-2.5 text-sm font-medium text-slate-300 hover:bg-slate-800 transition-colors">
            Go to dashboard
        </a>
    </div>
</div>
@endsection
