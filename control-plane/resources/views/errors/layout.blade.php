<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $code }} – {{ config('app.name', 'sshship') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">
    <style>
        :root {
            color-scheme: dark;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: #020617;
            color: #f8fafc;
            font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }

        .card {
            width: 100%;
            max-width: 32rem;
            text-align: center;
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: #e2e8f0;
            text-decoration: none;
            font-weight: 600;
            margin-bottom: 2rem;
        }

        .brand-muted,
        .message {
            color: #94a3b8;
        }

        .code {
            margin: 0 0 1rem;
            font-size: clamp(4rem, 15vw, 6rem);
            line-height: 1;
            font-weight: 800;
            color: #a78bfa;
        }

        .title {
            margin: 0 0 0.75rem;
            font-size: 1.25rem;
            font-weight: 600;
            color: #f8fafc;
        }

        .message {
            margin: 0 0 2rem;
            line-height: 1.65;
            font-size: 0.95rem;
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
            font-size: 0.95rem;
            font-weight: 600;
            transition: opacity 0.15s ease-in-out;
        }

        .btn:hover {
            opacity: 0.92;
        }

        .btn-secondary {
            border: 1px solid #334155;
            background: #1e293b;
            color: #e2e8f0;
        }

        .btn-primary {
            background: #4f46e5;
            color: #ffffff;
        }
    </style>
</head>
<body>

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

</body>
</html>
