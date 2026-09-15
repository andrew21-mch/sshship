@php
    $kindLabel = fn(string $k) => match($k) {
        'systemd' => 'Systemd',
        'docker' => 'Docker',
        'pm2' => 'PM2',
        'metric' => 'Host',
        'recovery' => 'Recovered',
        'uptime' => 'Uptime',
        'health' => 'Health',
        'log' => 'Logs',
        'downtime_risk' => 'Downtime risk',
        default => ucfirst($k),
    };

    $subject = $subject ?? '⚠ Alerts summary | sshship';
    $preheader = $preheader ?? ('Alerts grouped by server (generated '.$generatedAt.').');
@endphp

@extends('emails.layouts.light', ['subject' => $subject, 'preheader' => $preheader, 'recipientName' => $recipientName ?? null])

@section('heading', 'Alerts summary')

@section('intro')
    <div class="tiny muted">Generated: {{ $generatedAt }}</div>
@endsection

@section('content')
    <div class="panel" style="margin-top:12px;">
        @foreach($items as $item)
            @php
                $server = (string) ($item['server'] ?? 'Server');
                $kind = (string) ($item['kind'] ?? 'alert');
                $lines = (array) ($item['lines'] ?? []);
            @endphp
            <div style="padding: 10px 0; border-top: 1px solid #e5e7eb;">
                <div style="display:flex; flex-wrap:wrap; gap: 10px; align-items:baseline; justify-content:space-between;">
                    <div style="font-weight:600; color:#111827;">{{ $server }}</div>
                    <div class="tiny muted">{{ $kindLabel($kind) }}</div>
                </div>
                @if(empty($lines))
                    <div class="tiny muted" style="margin-top:6px;">—</div>
                @else
                    <ul>
                        @foreach($lines as $ln)
                            @php $t = trim(str_replace(['**', '`'], '', (string) $ln)); @endphp
                            <li>{{ $t }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endforeach
    </div>
    <div class="tiny muted" style="margin-top:12px;">
        Non-critical alerts are grouped into one email. Critical issues still notify immediately.
    </div>
@endsection
