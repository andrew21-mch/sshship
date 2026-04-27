<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Compliance report · {{ $project->name }} · Scan #{{ $scan->id }}</title>
    <style>
        @page { margin: 22px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #0f172a; }
        .muted { color:#475569; }
        .h1 { font-size: 18px; font-weight: 800; margin: 0 0 6px; }
        .card { border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; margin-bottom: 12px; }
        .pill { display:inline-block; border: 1px solid #cbd5e1; border-radius: 999px; padding: 4px 10px; font-size: 10px; color:#0f172a; }
        .pill.warn { border-color: #f59e0b; background: #fffbeb; }
        .pill.ok { border-color: #10b981; background: #ecfdf5; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #e2e8f0; padding: 8px 6px; text-align:left; vertical-align: top; }
        th { font-size: 10px; color:#64748b; }
        code { font-family: DejaVu Sans Mono, monospace; font-size: 10px; color:#0f172a; }
    </style>
</head>
<body>
@php
    $flagged = $scan->items->where('is_flagged', true);
@endphp

<div class="card">
    <div class="muted" style="font-size:10px;">sshship compliance report</div>
    <div class="h1">{{ $project->name }} · Scan #{{ $scan->id }}</div>
    <div class="muted" style="font-size:10px;">
        Status: <code>{{ $scan->status }}</code>
        · Created: <code>{{ $scan->created_at }}</code>
        @if($scan->finished_at) · Finished: <code>{{ $scan->finished_at }}</code> @endif
    </div>

    <div style="margin-top: 10px;">
        <span class="pill {{ ((int)$scan->packages_flagged) > 0 ? 'warn' : 'ok' }}">
            {{ number_format((int)$scan->packages_total) }} packages · {{ number_format((int)$scan->packages_flagged) }} flagged
        </span>
        <span class="pill {{ ((int)$scan->packages_unknown_license) > 0 ? 'warn' : 'ok' }}">
            Unknown licenses: {{ number_format((int)$scan->packages_unknown_license) }}
        </span>
    </div>
</div>

<div class="card">
    <div style="font-weight:700; margin-bottom: 6px;">Summary</div>
    <div class="muted" style="font-size:10px;">
        Best-effort scan based on lockfiles / installed dependencies at <code>{{ $project->deploy_path }}</code>.
        Validate flagged findings before taking action.
    </div>
</div>

<div class="card">
    <div style="font-weight:700; margin-bottom: 8px;">Flagged packages</div>
    @if ($flagged->isEmpty())
        <div class="muted" style="font-size:10px;">No flagged packages in this scan.</div>
    @else
        <table>
            <thead>
            <tr>
                <th style="width: 70px;">Eco</th>
                <th>Package</th>
                <th style="width: 100px;">Version</th>
                <th style="width: 140px;">License</th>
                <th>Reason</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($flagged as $it)
                <tr>
                    <td><code>{{ $it->ecosystem }}</code></td>
                    <td>
                        <div style="font-weight:600;">{{ $it->name }}</div>
                        @if ($it->path)<div class="muted" style="font-size:10px;"><code>{{ $it->path }}</code></div>@endif
                    </td>
                    <td><code>{{ $it->version ?: '—' }}</code></td>
                    <td><code>{{ $it->license ?: 'UNKNOWN' }}</code></td>
                    <td class="muted" style="font-size:10px;">{{ $it->flag_reason ?: '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>

<div class="card">
    <div style="font-weight:700; margin-bottom: 6px;">Top recommendations</div>
    <ul class="muted" style="margin:0; padding-left: 16px; font-size:10px; line-height: 1.5;">
        <li>If a package is AGPL/GPL/LGPL, confirm it’s acceptable for your distribution model or replace it.</li>
        <li>For UNKNOWN licenses, check upstream repository for LICENSE or metadata.</li>
        <li>Keep an attribution/NOTICE file if required.</li>
    </ul>
</div>
</body>
</html>

