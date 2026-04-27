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

    $badgeTone = ($openIncidents > 0 || $failed > 0) ? 'amber' : 'emerald';
@endphp

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <meta name="supported-color-schemes" content="dark">
    <title>{{ $subjectLine }}</title>
    <style>
        body { margin:0; padding:0; background:#020617; color:#e2e8f0; font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Inter, Arial; }
        a { color:#34d399; text-decoration:none; }
        .wrap { width:100%; padding: 22px 10px; }
        .container { max-width: 760px; margin: 0 auto; }
        .card { background: rgba(15,23,42,0.72); border: 1px solid rgba(148,163,184,0.18); border-radius: 16px; padding: 18px; }
        .muted { color:#94a3b8; }
        .tiny { font-size:12px; line-height: 1.45; }
        .h1 { font-size: 18px; font-weight: 800; letter-spacing: -0.01em; margin: 0; color:#f8fafc; }
        .row { display:flex; flex-wrap:wrap; gap: 10px; align-items: center; justify-content: space-between; }
        .badge { display:inline-block; border-radius: 999px; padding: 6px 10px; font-size: 11px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
        .badge.emerald { border: 1px solid rgba(16,185,129,0.35); background: rgba(16,185,129,0.10); color:#a7f3d0; }
        .badge.amber { border: 1px solid rgba(245,158,11,0.35); background: rgba(245,158,11,0.10); color:#fde68a; }
        .grid { display:grid; grid-template-columns: 1fr; gap: 12px; }
        @media (min-width: 640px) { .grid { grid-template-columns: 1fr 1fr; } }
        .metric { border: 1px solid rgba(148,163,184,0.14); background: rgba(2,6,23,0.35); border-radius: 14px; padding: 12px; }
        .metric .k { font-size: 11px; color:#94a3b8; }
        .metric .v { margin-top: 6px; font-size: 18px; font-weight: 800; color:#e2e8f0; letter-spacing: -0.01em; }
        .btn { display:inline-block; background:#10b981; color:#020617 !important; font-weight: 800; font-size: 12px; padding: 10px 14px; border-radius: 12px; }
        .hr { height: 1px; background: rgba(148,163,184,0.16); margin: 14px 0; }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="container">
            <div class="card">
                <div class="row">
                    <div>
                        <div class="tiny muted">sshship</div>
                        <h1 class="h1">Weekly report</h1>
                        <div class="tiny muted" style="margin-top:4px;">
                            Range: <span style="color:#cbd5e1;">{{ $since }}</span> → <span style="color:#cbd5e1;">{{ $until }}</span>
                        </div>
                    </div>
                    <div>
                        <span class="badge {{ $badgeTone }}">{{ $openIncidents > 0 ? 'Needs attention' : 'All good' }}</span>
                    </div>
                </div>

                <div class="hr"></div>

                <div class="grid">
                    <div class="metric">
                        <div class="k">Deployments (7d)</div>
                        <div class="v">{{ number_format($success) }} <span class="muted" style="font-weight:700;">success</span></div>
                        <div class="tiny muted" style="margin-top:4px;">{{ number_format($failed) }} failed</div>
                    </div>
                    <div class="metric">
                        <div class="k">Monitoring</div>
                        <div class="v">{{ number_format($openIncidents) }} <span class="muted" style="font-weight:700;">open incidents</span></div>
                        <div class="tiny muted" style="margin-top:4px;">{{ number_format($alertsTriggered) }} alerts triggered · Peak CPU: {{ $cpuPeakLabel }}</div>
                    </div>
                </div>

                <div class="hr"></div>

                <div class="row">
                    <div class="tiny muted">
                        Tip: review failed deploys and resolve recurring alerts to reduce downtime risk.
                    </div>
                    <div>
                        <a class="btn" href="{{ $dashboard }}">Open dashboard →</a>
                    </div>
                </div>

                <div class="tiny muted" style="margin-top: 14px;">
                    You’re receiving this because monitoring is enabled on your account.
                </div>
            </div>
        </div>
    </div>
</body>
</html>

