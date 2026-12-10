@php
    /** @var string|null $subject */
    $subject = isset($subject) ? (string) $subject : null;
    /** @var string|null $preheader */
    $preheader = isset($preheader) ? (string) $preheader : null;
    /** @var string|null $recipientName */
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
    <meta name="color-scheme" content="dark">
    <meta name="supported-color-schemes" content="dark">
    <title>{{ $subject ?? $appName }}</title>
    @if($preheader)
        <style>.preheader{display:none!important;visibility:hidden;opacity:0;color:transparent;height:0;width:0;overflow:hidden;mso-hide:all}</style>
    @endif
    <style>
        :root { color-scheme: dark; supported-color-schemes: dark; }
        body { margin:0; padding:0; background:#020617; color:#e2e8f0; font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Inter, Arial; }
        a { color:#34d399; text-decoration:none; }
        .wrap { width:100%; padding: 28px 12px; background: linear-gradient(180deg, #020617 0%, #0b1220 50%, #020617 100%); }
        .container { max-width: 640px; margin: 0 auto; }
        .card { background: rgba(15,23,42,0.92); border: 1px solid rgba(56,189,248,0.16); border-radius: 18px; padding: 22px; }
        .brand-row { display:flex; align-items:center; gap:10px; }
        .brand-name { font-size:14px; font-weight:700; color:#f8fafc; letter-spacing:-0.01em; }
        .brand-dot { color:#38bdf8; }
        .muted { color:#94a3b8; }
        .tiny { font-size:12px; line-height: 1.45; }
        .h1 { font-size: 18px; font-weight: 800; letter-spacing: -0.02em; margin: 0; color:#f8fafc; }
        .h2 { font-size: 14px; font-weight: 800; margin: 0; color:#f8fafc; }
        .hr { height: 1px; background: rgba(148,163,184,0.16); margin: 16px 0; }
        .btn { display:inline-block; background:#10b981; color:#020617 !important; font-weight: 800; font-size: 12px; padding: 10px 14px; border-radius: 12px; }
        .btn.secondary { background: rgba(56,189,248,0.12); border: 1px solid rgba(56,189,248,0.28); color:#e0f2fe !important; }
        .panel { border: 1px solid rgba(148,163,184,0.14); background: rgba(2,6,23,0.45); border-radius: 14px; padding: 12px; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', 'Courier New', monospace; }
        ul { margin: 8px 0 0; padding-left: 18px; }
        li { margin: 4px 0; }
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

            <div class="tiny" style="font-size:13px; line-height:1.6;">
                <div style="margin-bottom:10px;"><strong>Hello {{ $helloName }},</strong></div>
                @yield('intro')
                @yield('content')
                @yield('cta')
            </div>

            <div class="hr"></div>

            <div class="tiny muted">
                <div>
                    {{ __('Sent by') }} <a href="{{ $appUrl }}">{{ $appName }}</a>.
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
