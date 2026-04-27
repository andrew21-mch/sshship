@php
    $flagged = $scan->items->where('is_flagged', true);
    $unknown = $scan->items->filter(fn ($i) => ! $i->license);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Compliance report · {{ $project->name }} · Scan #{{ $scan->id }}</title>
    <style>
        :root { color-scheme: dark; }
        body { margin:0; font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Inter, Arial, "Apple Color Emoji","Segoe UI Emoji"; background:#020617; color:#e2e8f0; }
        .wrap { max-width: 980px; margin: 0 auto; padding: 24px; }
        .card { border: 1px solid rgba(148,163,184,0.18); background: rgba(15,23,42,0.65); border-radius: 14px; padding: 18px; }
        .muted { color: #94a3b8; }
        .tiny { font-size: 12px; }
        .h { font-weight: 800; letter-spacing: -0.01em; }
        .row { display:flex; gap: 14px; flex-wrap:wrap; }
        .pill { display:inline-block; border: 1px solid rgba(148,163,184,0.22); border-radius: 999px; padding: 4px 10px; font-size: 12px; color:#cbd5e1; }
        .pill.ok { border-color: rgba(16,185,129,0.35); background: rgba(16,185,129,0.10); color:#a7f3d0; }
        .pill.warn { border-color: rgba(245,158,11,0.40); background: rgba(245,158,11,0.12); color:#fde68a; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid rgba(148,163,184,0.12); padding: 10px 8px; text-align:left; vertical-align: top; }
        th { font-size: 12px; color:#94a3b8; }
        td { font-size: 13px; color:#e2e8f0; }
        code { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", monospace; font-size: 12px; color:#cbd5e1; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <div class="row" style="align-items:flex-start; justify-content:space-between;">
            <div>
                <div class="muted tiny">sshship compliance report</div>
                <h1 class="h" style="margin:6px 0 0; font-size: 20px;">{{ $project->name }} · Scan #{{ $scan->id }}</h1>
                <div class="muted tiny" style="margin-top:6px;">
                    Status: <code>{{ $scan->status }}</code>
                    · Created: <code>{{ $scan->created_at }}</code>
                    @if($scan->finished_at) · Finished: <code>{{ $scan->finished_at }}</code> @endif
                </div>
            </div>
            <div style="text-align:right;">
                <div class="pill {{ ((int)$scan->packages_flagged) > 0 ? 'warn' : 'ok' }}">
                    {{ number_format((int)$scan->packages_total) }} packages · {{ number_format((int)$scan->packages_flagged) }} flagged
                </div>
                <div class="muted tiny" style="margin-top:8px;">
                    Unknown licenses: <code>{{ number_format((int)$scan->packages_unknown_license) }}</code>
                </div>
            </div>
        </div>

        @if (!empty($pdfError ?? null))
            <div class="card" style="margin-top:14px; border-color: rgba(245,158,11,0.35); background: rgba(245,158,11,0.06);">
                <div class="h" style="font-size: 13px; margin-bottom: 4px;">PDF unavailable</div>
                <div class="tiny muted">{{ $pdfError }}</div>
                <div class="tiny muted" style="margin-top:6px;">Tip: install `dompdf/dompdf` on the server running the control-plane.</div>
            </div>
        @endif
    </div>

    <div class="card" style="margin-top: 16px;">
        <h2 class="h" style="margin: 0 0 10px; font-size: 14px;">Summary</h2>
        <div class="tiny muted">
            This report is best-effort based on lockfiles / installed dependencies at <code>{{ $project->deploy_path }}</code>.
            Validate any flagged license findings before taking action.
        </div>
        <div class="row" style="margin-top: 12px;">
            <div class="pill {{ $scan->packages_flagged ? 'warn' : 'ok' }}">Flagged: {{ number_format((int)$scan->packages_flagged) }}</div>
            <div class="pill {{ $scan->packages_unknown_license ? 'warn' : 'ok' }}">Unknown: {{ number_format((int)$scan->packages_unknown_license) }}</div>
            <div class="pill">Project: <code>#{{ $project->id }}</code></div>
            <div class="pill">Server: <code>#{{ $project->server_id }}</code></div>
        </div>
    </div>

    <div class="card" style="margin-top: 16px;">
        <h2 class="h" style="margin: 0 0 10px; font-size: 14px;">Flagged packages</h2>
        @if ($flagged->isEmpty())
            <div class="tiny muted">No flagged packages in this scan.</div>
        @else
            <table>
                <thead>
                <tr>
                    <th style="width: 90px;">Eco</th>
                    <th>Package</th>
                    <th style="width: 140px;">Version</th>
                    <th style="width: 200px;">License</th>
                    <th>Reason</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($flagged as $it)
                    <tr>
                        <td><code>{{ $it->ecosystem }}</code></td>
                        <td>
                            <div style="font-weight:600;">{{ $it->name }}</div>
                            @if ($it->path)<div class="tiny muted"><code>{{ $it->path }}</code></div>@endif
                        </td>
                        <td><code>{{ $it->version ?: '—' }}</code></td>
                        <td><code>{{ $it->license ?: 'UNKNOWN' }}</code></td>
                        <td class="tiny muted">{{ $it->flag_reason ?: '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="card" style="margin-top: 16px;">
        <h2 class="h" style="margin: 0 0 10px; font-size: 14px;">Top recommendations</h2>
        <ul class="tiny muted" style="margin:0; padding-left: 16px; line-height: 1.55;">
            <li>If a package is <b>AGPL/GPL/LGPL</b>, confirm it’s acceptable for your distribution model or replace it.</li>
            <li>For <b>UNKNOWN</b> licenses, check the upstream repository for a LICENSE file or package metadata.</li>
            <li>Keep an attribution/NOTICE file if your license obligations require it.</li>
        </ul>
    </div>
</div>
</body>
</html>

