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
    $brandLabel = 'sshship.cloud';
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
        .wrap { width:100%; padding: 22px 10px; }
        .container { max-width: 720px; margin: 0 auto; }
        .card { background: rgba(15,23,42,0.74); border: 1px solid rgba(148,163,184,0.18); border-radius: 18px; padding: 18px; }
        .muted { color:#94a3b8; }
        .tiny { font-size:12px; line-height: 1.45; }
        .h1 { font-size: 18px; font-weight: 850; letter-spacing: -0.01em; margin: 0; color:#f8fafc; }
        .h2 { font-size: 14px; font-weight: 800; margin: 0; color:#f8fafc; }
        .hr { height: 1px; background: rgba(148,163,184,0.16); margin: 14px 0; }
        .btn { display:inline-block; background:#10b981; color:#020617 !important; font-weight: 850; font-size: 12px; padding: 10px 14px; border-radius: 12px; }
        .btn.secondary { background: rgba(148,163,184,0.12); border: 1px solid rgba(148,163,184,0.22); color:#e2e8f0 !important; }
        .panel { border: 1px solid rgba(148,163,184,0.14); background: rgba(2,6,23,0.35); border-radius: 14px; padding: 12px; }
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
            <div class="tiny muted">{{ $brandLabel }}</div>
            <div style="margin-top:6px;">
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
                    Sent by <a href="{{ $appUrl }}">{{ $appName }}</a>.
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

