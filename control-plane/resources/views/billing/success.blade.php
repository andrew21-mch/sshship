@extends('layouts.app')
@php
    $isPaid = ($payment && ($payment->status ?? null) === 'paid');
    $isFailed = ($payment && ($payment->status ?? null) === 'failed');
    $isPending = ! $isPaid && ! $isFailed && $payment;
@endphp
@section('title', $isPaid ? 'Subscription Activated' : ($isFailed ? 'Payment Failed' : 'Payment Pending'))

@if ($isPending && $payment->created_at && $payment->created_at->gt(now()->subMinutes(15)))
    @push('head')
        {{-- Re-check with the provider every 8s while the payer approves on their phone. --}}
        <meta http-equiv="refresh" content="8">
    @endpush
@endif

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
            <h1 class="text-2xl font-bold text-slate-50">{{ __('You\'re all set!') }}</h1>
            <p class="mt-2 text-slate-400">
                {{ __('Your subscription is now active. Your plan limits have been updated and all features are unlocked.') }}
            </p>
        @elseif($isFailed)
            <h1 class="text-2xl font-bold text-slate-50">{{ __('Payment not completed') }}</h1>
            <p class="mt-2 text-slate-400">
                {{ $payment->failure_reason ?: 'The payment was declined or cancelled.' }} You have not been charged for a plan.
            </p>
        @else
            <h1 class="text-2xl font-bold text-slate-50">{{ __('Waiting for confirmation') }}</h1>
            <p class="mt-2 text-slate-400">
                {{ __('Approve the payment on your phone or the provider\'s page. This page updates automatically, and your plan activates as soon as the payment is confirmed. You can safely leave this page.') }}
            </p>
            @if($payment)
                <p class="mt-3 text-xs text-slate-500">
                    {{ __('Status:') }} <span class="font-mono text-slate-300">{{ $payment->status }}</span>
                    @if($payment->provider_reference)
                        · Ref: <span class="font-mono text-slate-300">{{ $payment->provider_reference }}</span>
                    @endif
                </p>
            @endif
        @endif
    </div>

    <div class="flex flex-col sm:flex-row items-center justify-center gap-3">
        <a href="{{ route('billing.index') }}"
           class="{{ $isPaid ? 'btn-primary' : 'inline-flex rounded-lg border border-amber-500/30 bg-amber-500/15 px-6 py-2.5 text-sm font-semibold text-amber-200 hover:bg-amber-500/20 transition-colors' }}">
            {{ $isPaid ? 'View billing' : 'Back to billing' }}
        </a>
        <a href="{{ route('dashboard') }}"
           class="rounded-lg border border-slate-700 px-6 py-2.5 text-sm font-medium text-slate-300 hover:bg-slate-800 transition-colors">
            {{ __('Go to dashboard') }}
        </a>
    </div>
</div>
@endsection
