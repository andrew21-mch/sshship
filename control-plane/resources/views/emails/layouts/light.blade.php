@php
    $subject = isset($subject) ? (string) $subject : null;
    $preheader = isset($preheader) ? (string) $preheader : null;
    $recipientName = isset($recipientName) ? trim((string) $recipientName) : '';
    $helloName = $recipientName !== '' ? $recipientName : 'there';

    $appName = (string) config('app.name', 'sshship');
    $appUrl = (string) config('app.url', url('/'));
    $brandLabel = 'sshship.cloud';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $subject ?? $appName }}</title>
    @if($preheader)
        <style>.preheader{display:none!important;visibility:hidden;opacity:0;color:transparent;height:0;width:0;overflow:hidden;mso-hide:all}</style>
    @endif
    <style>
        body { margin:0; padding:0; background:#ffffff; color:#111827; font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Inter, Arial, sans-serif; }
        a { color:#111827; text-decoration:underline; }
        .wrap { width:100%; padding:24px 12px; background:#ffffff; }
        .container { max-width:600px; margin:0 auto; }
        .card { background:#ffffff; border:1px solid #e5e7eb; border-radius:8px; padding:24px; }
        .muted { color:#6b7280; }
        .tiny { font-size:13px; line-height:1.55; }
        .h1 { font-size:18px; font-weight:600; margin:0; color:#111827; }
        .hr { height:1px; background:#e5e7eb; margin:16px 0; border:0; }
        .btn { display:inline-block; background:#111827; color:#ffffff !important; font-weight:600; font-size:13px; padding:10px 16px; border-radius:6px; text-decoration:none !important; }
        .panel { border:1px solid #e5e7eb; background:#f9fafb; border-radius:6px; padding:14px; color:#374151; }
        ul { margin:8px 0 0; padding-left:18px; }
        li { margin:4px 0; color:#374151; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', 'Courier New', monospace; font-size:12px; }
        .stat-ok { color:#374151; font-weight:600; }
        .stat-warn { color:#111827; font-weight:600; }
        @media (prefers-color-scheme: dark) {
            body, .wrap, .card, .panel { background:#ffffff !important; }
            body, .h1, .card, .panel, .panel strong, li { color:#111827 !important; }
            .muted, .tiny.muted { color:#6b7280 !important; }
            a { color:#111827 !important; }
            .btn { background:#111827 !important; color:#ffffff !important; }
        }
    </style>
</head>
<body>
@if($preheader)
    <div class="preheader">{{ $preheader }}</div>
@endif
<div class="wrap">
    <div class="container">
        <div class="card">
            <div class="tiny muted">{{ $brandLabel }}</div>
            <div style="margin-top:8px;">
                <h1 class="h1">@yield('heading')</h1>
            </div>

            <div class="hr"></div>

            <div class="tiny" style="font-size:14px; line-height:1.6; color:#374151;">
                <div style="margin-bottom:12px;"><strong style="color:#111827;">Hello {{ $helloName }},</strong></div>
                @yield('intro')
                @yield('content')
                @yield('cta')
            </div>

            <div class="hr"></div>

            <div class="tiny muted">
                <div>
                    Sent by <a href="{{ $appUrl }}" style="color:#374151; text-decoration:underline;">{{ $appName }}</a>.
                </div>
                <div style="margin-top:6px;">
                    If you didn’t expect this email, you can ignore it.
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
