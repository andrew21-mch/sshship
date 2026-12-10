@php
    $subject = isset($subject) ? (string) $subject : null;
    $preheader = isset($preheader) ? (string) $preheader : null;
    $recipientName = isset($recipientName) ? trim((string) $recipientName) : '';
    $helloName = $recipientName !== '' ? $recipientName : 'there';

    $appName = (string) config('app.name', 'sshship');
    $appUrl = (string) config('app.url', url('/'));
    $brandLabel = config('stackpilot.brand_host');
    $logoUrl = rtrim($appUrl, '/') . '/brand/sshship-mark.svg';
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
        body { margin:0; padding:0; background:#f8fafc; color:#0f172a; font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Inter, Arial, sans-serif; }
        a { color:#059669; text-decoration:underline; }
        .wrap { width:100%; padding:28px 12px; background:#f1f5f9; }
        .container { max-width:600px; margin:0 auto; }
        .card { background:#ffffff; border:1px solid #e2e8f0; border-radius:14px; padding:24px; box-shadow: 0 10px 30px -18px rgba(15,23,42,0.25); }
        .brand-row { display:flex; align-items:center; gap:10px; }
        .brand-name { font-size:14px; font-weight:700; color:#0f172a; }
        .brand-dot { color:#0284c7; }
        .muted { color:#64748b; }
        .tiny { font-size:13px; line-height:1.55; }
        .h1 { font-size:18px; font-weight:700; margin:0; color:#0f172a; letter-spacing:-0.02em; }
        .hr { height:1px; background:#e2e8f0; margin:16px 0; border:0; }
        .btn { display:inline-block; background:#10b981; color:#022c22 !important; font-weight:700; font-size:13px; padding:10px 16px; border-radius:10px; text-decoration:none !important; }
        .panel { border:1px solid #e2e8f0; background:#f8fafc; border-radius:10px; padding:14px; color:#334155; }
        ul { margin:8px 0 0; padding-left:18px; }
        li { margin:4px 0; color:#334155; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', 'Courier New', monospace; font-size:12px; }
        .stat-ok { color:#047857; font-weight:600; }
        .stat-warn { color:#b45309; font-weight:600; }
        @media (prefers-color-scheme: dark) {
            body, .wrap { background:#f1f5f9 !important; }
            .card, .panel { background:#ffffff !important; }
            body, .h1, .card, .panel, .panel strong, li, .brand-name { color:#0f172a !important; }
            .muted, .tiny.muted { color:#64748b !important; }
            a { color:#047857 !important; }
            .btn { background:#10b981 !important; color:#022c22 !important; }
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
            <div class="brand-row">
                <img src="{{ $logoUrl }}" width="28" height="28" alt="sshship" style="display:block;border:0;">
                <div class="brand-name">sshship<span class="brand-dot">.cloud</span></div>
            </div>
            <div style="margin-top:14px;">
                <h1 class="h1">@yield('heading')</h1>
            </div>

            <div class="hr"></div>

            <div class="tiny" style="font-size:14px; line-height:1.6; color:#334155;">
                <div style="margin-bottom:12px;"><strong style="color:#0f172a;">Hello {{ $helloName }},</strong></div>
                @yield('intro')
                @yield('content')
                @yield('cta')
            </div>

            <div class="hr"></div>

            <div class="tiny muted">
                <div>
                    {{ __('Sent by') }} <a href="{{ $appUrl }}" style="color:#047857; text-decoration:underline;">{{ $appName }}</a>.
                </div>
                <div style="margin-top:6px;">
                    {{ __('If you didn\'t expect this email, you can ignore it.') }}
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
