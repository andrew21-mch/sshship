@php
    $amt = number_format(((int) $payment->amount_cents) / 100, 2);
    $currency = strtoupper((string) $payment->currency);
    $status = strtoupper((string) $payment->status);
    $date = $payment->paid_at ?? $payment->created_at;
    $receiptUrl = route('billing.payments.receipt', $payment);
    $name = isset($recipientName) ? trim((string) $recipientName) : '';
@endphp
Hello {{ $name !== '' ? $name : 'there' }},

Payment receipt — {{ config('stackpilot.brand_host') }}

Workspace: {{ $team->name }}
Status: {{ $status }}
Provider: {{ strtoupper((string) $payment->provider) }}
Plan: {{ ucfirst((string) $payment->plan_code) }} ({{ (string) $payment->interval }})
Amount: {{ $amt }} {{ $currency }}
Date: {{ $date?->format('Y-m-d H:i:s') ?? '—' }}
Receipt #: {{ $payment->id }}

Download receipt:
{{ $receiptUrl }}

