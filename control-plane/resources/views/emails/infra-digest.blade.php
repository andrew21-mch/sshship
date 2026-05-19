@php
    $kindLabel = fn(string $k) => match($k) {
        'systemd' => 'Systemd',
        'docker' => 'Docker',
        default => strtoupper($k),
    };

    $subject = $subject ?? '⚠ Infra alerts summary | sshship';
    $preheader = $preheader ?? ('Infra alerts grouped by server (generated '.$generatedAt.').');
@endphp

@extends('emails.layouts.light', ['subject' => $subject, 'preheader' => $preheader, 'recipientName' => $recipientName ?? null])

@section('heading', 'Infra alerts summary')

@section('intro')
    <div class="tiny muted">Generated: {{ $generatedAt }}</div>
@endsection

@section('content')
    <div class="panel" style="margin-top:12px;">
        @foreach($items as $item)
            @php
                $server = (string) ($item['server'] ?? 'Server');
                $kind = (string) ($item['kind'] ?? 'infra');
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
        You’re receiving this because infra alerts are enabled for your servers.
    </div>
@endsection

