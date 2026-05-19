@php
    $range = $report['range'] ?? [];
    $deploy = $report['deployments'] ?? [];
    $mon = $report['monitoring'] ?? [];
    $links = $report['links'] ?? [];

    $since = (string) ($range['since'] ?? '');
    $until = (string) ($range['until'] ?? '');
    $dashboard = (string) ($links['dashboard'] ?? url('/dashboard'));

    $success = (int) ($deploy['success'] ?? 0);
    $failed = (int) ($deploy['failed'] ?? 0);

    $openIncidents = (int) ($mon['open_incidents'] ?? 0);
    $alertsTriggered = (int) ($mon['alerts_triggered'] ?? 0);
    $cpuPeak = $mon['cpu_peak_hourly_max'] ?? null;
    $cpuPeakLabel = is_numeric($cpuPeak) ? (string) round((float) $cpuPeak, 1).'%' : 'n/a';

    $needsAttention = $openIncidents > 0 || $failed > 0;

    $subject = $subject ?? $subjectLine;
    $preheader = $preheader ?? ($needsAttention
        ? 'Weekly report: review incidents and failed deploys.'
        : 'Weekly report: all systems look healthy.');
@endphp

@extends('emails.layouts.light', ['subject' => $subject, 'preheader' => $preheader, 'recipientName' => $recipientName ?? null])

@section('heading', 'Weekly report')

@section('intro')
    <div class="tiny muted">
        Range: <span style="color:#111827;">{{ $since }}</span> → <span style="color:#111827;">{{ $until }}</span>
        <span style="margin:0 8px;">·</span>
        <span class="{{ $needsAttention ? 'stat-warn' : 'stat-ok' }}">
            {{ $needsAttention ? 'Needs attention' : 'All good' }}
        </span>
    </div>
@endsection

@section('content')
    <div class="panel" style="margin-top:12px;">
        <div style="display:flex; flex-wrap:wrap; gap: 16px; justify-content:space-between;">
            <div style="min-width: 220px;">
                <div class="tiny muted">Deployments (7d)</div>
                <div style="margin-top:6px; font-size:18px; font-weight:600; color:#111827;">
                    {{ number_format($success) }} <span class="muted" style="font-weight:500;">success</span>
                </div>
                <div class="tiny muted" style="margin-top:4px;">{{ number_format($failed) }} failed</div>
            </div>
            <div style="min-width: 220px;">
                <div class="tiny muted">Monitoring</div>
                <div style="margin-top:6px; font-size:18px; font-weight:600; color:#111827;">
                    {{ number_format($openIncidents) }} <span class="muted" style="font-weight:500;">open incidents</span>
                </div>
                <div class="tiny muted" style="margin-top:4px;">
                    {{ number_format($alertsTriggered) }} alerts triggered · Peak CPU: {{ $cpuPeakLabel }}
                </div>
            </div>
        </div>
    </div>
    <div class="tiny muted" style="margin-top:12px;">
        Tip: review failed deploys and resolve recurring alerts to reduce downtime risk.
    </div>
@endsection

@section('cta')
    <div style="margin-top:16px;">
        <a class="btn" href="{{ $dashboard }}">Open dashboard</a>
    </div>
    <div class="tiny muted" style="margin-top:12px;">
        You’re receiving this because monitoring is enabled on your account.
    </div>
@endsection
