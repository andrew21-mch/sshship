<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="font-family: system-ui, sans-serif; line-height: 1.5; color: #0f172a; max-width: 680px; margin: 0 auto; padding: 24px;">
@php
    $kindLabel = fn(string $k) => match($k) {
        'systemd' => 'Systemd',
        'docker' => 'Docker',
        default => strtoupper($k),
    };
    $kindColor = fn(string $k) => match($k) {
        'systemd' => '#38bdf8',
        'docker' => '#a78bfa',
        default => '#f59e0b',
    };
@endphp

    <div style="margin-bottom: 18px;">
        <div style="font-size: 12px; color: #64748b;">sshship.cloud</div>
        <h1 style="font-size: 18px; margin: 6px 0 0;">Infra alerts summary</h1>
        <p style="margin: 8px 0 0; color: #64748b; font-size: 13px;">Generated: {{ $generatedAt }}</p>
    </div>

    <div style="border: 1px solid #e2e8f0; border-radius: 12px;">
        <table style="width: 100%; border-collapse: collapse; table-layout: fixed;">
            <thead style="background:#0b1220;">
            <tr>
                <th style="text-align:left; padding: 12px 12px; font-size: 12px; color:#94a3b8; letter-spacing: .06em; text-transform: uppercase; word-break: break-word;">Server</th>
                <th style="text-align:left; padding: 12px 12px; font-size: 12px; color:#94a3b8; letter-spacing: .06em; text-transform: uppercase; word-break: break-word; width: 110px;">Type</th>
                <th style="text-align:left; padding: 12px 12px; font-size: 12px; color:#94a3b8; letter-spacing: .06em; text-transform: uppercase; word-break: break-word;">Details</th>
            </tr>
            </thead>
            <tbody>
            @foreach($items as $item)
                @php
                    $server = (string) ($item['server'] ?? 'Server');
                    $kind = (string) ($item['kind'] ?? 'infra');
                    $lines = (array) ($item['lines'] ?? []);
                @endphp
                <tr style="border-top: 1px solid #e2e8f0;">
                    <td style="padding: 12px 12px; font-size: 13px; color: #0f172a; font-weight: 700; vertical-align: top; word-break: break-word; white-space: normal;">
                        {{ $server }}
                    </td>
                    <td style="padding: 12px 12px; font-size: 12px; vertical-align: top; word-break: break-word; white-space: normal;">
                        <span style="display:inline-block; border-radius: 999px; padding: 4px 10px; background: {{ $kindColor($kind) }}20; border: 1px solid {{ $kindColor($kind) }}55; color: {{ $kindColor($kind) }}; font-weight: 700;">
                            {{ $kindLabel($kind) }}
                        </span>
                    </td>
                    <td style="padding: 12px 12px; font-size: 13px; color: #334155; word-break: break-word; white-space: normal;">
                        @if(empty($lines))
                            <span style="color:#64748b;">—</span>
                        @else
                            <ul style="margin: 0; padding-left: 18px;">
                                @foreach($lines as $ln)
                                    @php
                                        $t = trim(str_replace(['**', '`'], '', (string) $ln));
                                    @endphp
                                    <li style="margin: 2px 0;">{{ $t }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <p style="margin: 14px 0 0; font-size: 12px; color: #64748b;">
        You’re receiving this because infra alerts are enabled for your servers.
    </p>
</body>
</html>

