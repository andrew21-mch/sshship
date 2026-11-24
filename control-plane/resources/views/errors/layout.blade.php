<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $code }} · {{ config('app.name', 'sshship') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|space-grotesk:600,700&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|space-grotesk:600,700&display=swap" rel="stylesheet"></noscript>
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            color: #f8fafc;
            font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background:
                radial-gradient(ellipse 70% 50% at 50% -10%, rgba(16, 185, 129, 0.16), transparent 55%),
                radial-gradient(ellipse 50% 40% at 90% 20%, rgba(56, 189, 248, 0.12), transparent 50%),
                radial-gradient(ellipse 40% 35% at 10% 90%, rgba(37, 99, 235, 0.08), transparent 45%),
                #020617;
            position: relative;
            overflow: hidden;
        }
        body::before {
            content: "";
            position: absolute;
            inset: 0;
            background-image:
                linear-gradient(rgba(148 163 184 / 0.06) 1px, transparent 1px),
                linear-gradient(90deg, rgba(16 185 129 / 0.05) 1px, transparent 1px);
            background-size: 48px 48px;
            mask-image: radial-gradient(ellipse 70% 60% at 50% 40%, black 15%, transparent 75%);
            pointer-events: none;
        }
        .shell {
            position: relative;
            width: 100%;
            max-width: 80rem;
            margin: 0 auto;
        }
        .card {
            width: 100%;
            max-width: 32rem;
            margin: 0 auto;
            text-align: center;
            padding: 2rem 1.5rem;
            border-radius: 1rem;
            border: 1px solid rgba(51, 65, 85, 0.8);
            background: rgba(15, 23, 42, 0.72);
            backdrop-filter: blur(10px);
            box-shadow: 0 24px 60px -20px rgba(0, 0, 0, 0.55);
        }
        .brand {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: #e2e8f0;
            text-decoration: none;
            font-weight: 600;
            margin-bottom: 1.75rem;
        }
        .brand-muted { color: rgba(56, 189, 248, 0.85); }
        .code {
            margin: 0 0 0.75rem;
            font-family: "Space Grotesk", Inter, system-ui, sans-serif;
            font-size: clamp(3.5rem, 12vw, 5.5rem);
            line-height: 1;
            font-weight: 700;
            letter-spacing: -0.03em;
            background: linear-gradient(135deg, #34d399 0%, #38bdf8 55%, #60a5fa 100%);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }
        .title {
            margin: 0 0 0.75rem;
            font-family: "Space Grotesk", Inter, system-ui, sans-serif;
            font-size: 1.35rem;
            font-weight: 600;
            letter-spacing: -0.02em;
            color: #f8fafc;
        }
        .message {
            margin: 0 0 1.75rem;
            line-height: 1.65;
            font-size: 0.95rem;
            color: #94a3b8;
        }
        .actions {
            display: flex;
            gap: 0.75rem;
            justify-content: center;
            flex-wrap: wrap;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1rem;
            border-radius: 0.75rem;
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 600;
            transition: opacity 0.15s ease-in-out, background 0.15s ease-in-out;
        }
        .btn:hover { opacity: 0.93; }
        .btn-secondary {
            border: 1px solid #334155;
            background: rgba(30, 41, 59, 0.9);
            color: #e2e8f0;
        }
        .btn-primary {
            background: #10b981;
            color: #020617;
        }
        .reference {
            margin: 0 0 1.5rem;
            padding: 0.75rem 1rem;
            border-radius: 0.75rem;
            border: 1px solid #334155;
            background: rgba(2, 6, 23, 0.55);
            color: #94a3b8;
            font-size: 0.85rem;
            line-height: 1.5;
            text-align: left;
        }
        .reference code {
            color: #e2e8f0;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.8rem;
            word-break: break-all;
        }
        .diagnostics {
            margin: 0 0 1.5rem;
            text-align: left;
            border-radius: 0.75rem;
            border: 1px solid #7f1d1d;
            background: #1a0f12;
            overflow: hidden;
        }
        .diagnostics-head {
            padding: 0.75rem 1rem;
            border-bottom: 1px solid #7f1d1d;
            color: #fecaca;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .diagnostics-body {
            padding: 1rem;
            color: #fca5a5;
            font-size: 0.85rem;
            line-height: 1.55;
        }
        .diagnostics-body pre {
            margin: 0.75rem 0 0;
            padding: 0.75rem;
            border-radius: 0.5rem;
            background: #0f172a;
            color: #cbd5e1;
            font-size: 0.75rem;
            line-height: 1.45;
            overflow-x: auto;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .diagnostics-meta {
            color: #94a3b8;
            font-size: 0.78rem;
            margin-top: 0.35rem;
        }
    </style>
</head>
<body>

@php
    $exception = $exception ?? null;
    $errorReference = request()->attributes->get('error_reference');
    $showDiagnostics = (bool) config('app.debug') || (auth()->check() && auth()->user()?->isAdmin());
@endphp

<div class="shell">
    <div class="card">
        <div>
            <a href="{{ url('/') }}" class="brand">
                <img src="{{ asset('brand/sshship-mark.svg') }}" alt="sshship" style="height:2rem;width:2rem;">
                <span>sshship<span class="brand-muted">.cloud</span></span>
            </a>
        </div>

        <p class="code">{{ $code }}</p>
        <h1 class="title">{{ $title }}</h1>
        <p class="message">{{ $message }}</p>

        @if (($code ?? '') === '500' && $errorReference)
            <p class="reference">
                Reference ID:
                <code>{{ $errorReference }}</code><br>
                Share this ID if you contact support. It is also written to the server logs.
            </p>
        @endif

        @if (($code ?? '') === '500' && $showDiagnostics && $exception instanceof \Throwable)
            <div class="diagnostics">
                <div class="diagnostics-head">Error details</div>
                <div class="diagnostics-body">
                    <div><strong>{{ $exception::class }}</strong></div>
                    <div>{{ $exception->getMessage() }}</div>
                    <div class="diagnostics-meta">{{ $exception->getFile() }}:{{ $exception->getLine() }}</div>
                    <pre>{{ $exception->getTraceAsString() }}</pre>
                </div>
            </div>
        @endif

        <div class="actions">
            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}"
               class="btn btn-secondary">
                Go back
            </a>
            <a href="{{ url('/dashboard') }}"
               class="btn btn-primary">
                Dashboard
            </a>
        </div>
    </div>
</div>

</body>
</html>
