@extends('layouts.app')

@section('title', 'Payment received')

@section('content')
<div class="max-w-2xl">
    <div class="rounded-xl border border-emerald-500/20 bg-emerald-500/10 px-5 py-5">
        <h1 class="text-xl font-semibold text-emerald-200">Payment received</h1>
        <p class="mt-2 text-sm text-slate-300">
            Your VPS is being provisioned. This page doesn’t wait for completion — you can track progress on the orders page.
        </p>
        @if($sessionId)
            <p class="mt-3 text-xs text-slate-500">
                Session: <span class="font-mono">{{ $sessionId }}</span>
            </p>
        @endif
        <div class="mt-4">
            <a href="{{ route('vps-orders.index') }}"
               class="inline-flex items-center rounded-lg bg-slate-200 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-white transition-colors">
                View orders →
            </a>
        </div>
    </div>
</div>
@endsection

