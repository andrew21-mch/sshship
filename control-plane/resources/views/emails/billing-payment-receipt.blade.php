@php
    $amt = number_format(((int) $payment->amount_cents) / 100, 2);
    $currency = strtoupper((string) $payment->currency);
    $status = strtoupper((string) $payment->status);
    $date = $payment->paid_at ?? $payment->created_at;
    $receiptUrl = route('billing.payments.receipt', $payment);

    $subject = $subject ?? 'Payment receipt | sshship';
    $preheader = $preheader ?? "Receipt #{$payment->id} — {$amt} {$currency}.";
@endphp

@extends('emails.layouts.base', ['subject' => $subject, 'preheader' => $preheader, 'recipientName' => $recipientName ?? null])

@section('heading', 'Payment receipt')

@section('intro')
    <div class="panel">
        <div style="display:flex; flex-wrap:wrap; gap: 10px; justify-content:space-between;">
            <div>
                <div class="tiny muted">{{ __('Workspace') }}</div>
                <div style="font-weight:850; margin-top:2px;">{{ $team->name }}</div>
            </div>
            <div style="text-align:right;">
                <div class="tiny muted">{{ __('Amount') }}</div>
                <div style="font-weight:900; font-size:16px; margin-top:2px;">{{ $amt }} {{ $currency }}</div>
            </div>
        </div>
        <div style="margin-top: 12px;">
            <div><strong>{{ __('Status:') }}</strong> {{ $status }}</div>
            <div><strong>{{ __('Provider:') }}</strong> {{ strtoupper((string) $payment->provider) }}</div>
            <div><strong>{{ __('Plan:') }}</strong> {{ ucfirst((string) $payment->plan_code) }} ({{ (string) $payment->interval }})</div>
            <div><strong>{{ __('Date:') }}</strong> {{ $date?->format('Y-m-d H:i:s') ?? '—' }}</div>
            <div><strong>{{ __('Receipt #:') }}</strong> {{ $payment->id }}</div>
            @if($payment->provider_reference)
                <div><strong>{{ __('Reference:') }}</strong> <span class="mono">{{ $payment->provider_reference }}</span></div>
            @elseif($payment->provider_resource_id)
                <div><strong>{{ __('Request id:') }}</strong> <span class="mono">{{ $payment->provider_resource_id }}</span></div>
            @endif
        </div>
    </div>
@endsection

@section('cta')
    <div style="margin-top:16px;">
        <a class="btn" href="{{ $receiptUrl }}">{{ __('Download receipt') }}</a>
    </div>
    <div class="tiny muted" style="margin-top:12px;">
        {{ __('Tip: open the receipt and use “Print / Save as PDF”.') }}
    </div>
@endsection

