<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="font-family: system-ui, sans-serif; line-height: 1.5; color: #0f172a; max-width: 560px; margin: 0 auto; padding: 24px;">
    <div style="margin-bottom: 18px;">
        <div style="font-size: 12px; color: #64748b;">sshship.cloud</div>
        <h1 style="font-size: 18px; margin: 6px 0 0;">Payment receipt</h1>
    </div>

    @php
        $amt = number_format(((int) $payment->amount_cents) / 100, 2);
        $currency = strtoupper((string) $payment->currency);
        $status = strtoupper((string) $payment->status);
        $date = $payment->paid_at ?? $payment->created_at;
        $receiptUrl = route('billing.payments.receipt', $payment);
    @endphp

    <div style="border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px;">
        <div style="display:flex; justify-content: space-between; gap: 16px; align-items: flex-start;">
            <div>
                <div style="font-size: 12px; color: #64748b;">Workspace</div>
                <div style="font-weight: 700; margin-top: 2px;">{{ $team->name }}</div>
            </div>
            <div style="text-align:right;">
                <div style="font-size: 12px; color: #64748b;">Amount</div>
                <div style="font-weight: 800; font-size: 16px; margin-top: 2px;">{{ $amt }} {{ $currency }}</div>
            </div>
        </div>

        <div style="margin-top: 14px; font-size: 13px; color: #334155;">
            <div><strong>Status:</strong> {{ $status }}</div>
            <div><strong>Provider:</strong> {{ strtoupper((string) $payment->provider) }}</div>
            <div><strong>Plan:</strong> {{ ucfirst((string) $payment->plan_code) }} ({{ (string) $payment->interval }})</div>
            <div><strong>Date:</strong> {{ $date?->format('Y-m-d H:i:s') ?? '—' }}</div>
            <div><strong>Receipt #:</strong> {{ $payment->id }}</div>
            @if($payment->provider_reference)
                <div><strong>Reference:</strong> <span style="font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', 'Courier New', monospace;">{{ $payment->provider_reference }}</span></div>
            @elseif($payment->provider_resource_id)
                <div><strong>Request id:</strong> <span style="font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', 'Courier New', monospace;">{{ $payment->provider_resource_id }}</span></div>
            @endif
        </div>
    </div>

    <div style="margin-top: 18px;">
        <a href="{{ $receiptUrl }}"
           style="display: inline-block; background: #10b981; color: #020617; text-decoration: none; padding: 10px 18px; border-radius: 10px; font-weight: 700;">
            Download receipt
        </a>
    </div>

    <p style="margin: 16px 0 0; font-size: 12px; color: #64748b;">
        Tip: open the receipt and use “Print / Save as PDF”.
    </p>
</body>
</html>

