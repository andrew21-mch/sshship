@extends('layouts.app')
@section('title', 'Terminal — '.$server->name)

@section('breadcrumb')
    <a href="{{ route('servers.index') }}" class="text-sm text-slate-500 hover:text-slate-300">Servers</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <a href="{{ route('servers.show', $server) }}" class="text-sm text-slate-500 hover:text-slate-300">{{ $server->name }}</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <span class="text-sm text-slate-400">Terminal</span>
@endsection

@section('content')
<div class="w-full flex flex-col" style="height: calc(100vh - 8rem)">

    {{-- Toolbar --}}
    <div class="flex items-center justify-between mb-3 shrink-0">
        <div>
            <h1 class="text-lg font-semibold text-slate-50">
                <span class="text-slate-500 font-normal">{{ $server->ssh_user }}@</span>{{ $server->name }}
                <span class="text-slate-600 text-sm font-normal ml-1">{{ $server->host }}:{{ $server->port }}</span>
            </h1>
        </div>
        <div class="flex items-center gap-2">
            <span id="term-status" class="inline-flex items-center gap-1.5 rounded-full border border-amber-500/40 bg-amber-500/10 px-3 py-1 text-xs font-medium text-amber-300">
                <span class="h-1.5 w-1.5 rounded-full bg-amber-400 animate-pulse"></span>
                Connecting…
            </span>
            <button id="term-reconnect" onclick="connectTerminal()"
                    class="hidden rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-700 transition-colors">
                Reconnect
            </button>
            <a href="{{ route('servers.show', $server) }}"
               class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-700 transition-colors">
                ← Server
            </a>
        </div>
    </div>

    {{-- Terminal container --}}
    <div id="terminal" class="flex-1 rounded-xl border border-slate-800 bg-black overflow-hidden"></div>
</div>

{{-- xterm.js from CDN --}}
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/xterm@5.3.0/css/xterm.min.css">
<script src="https://cdn.jsdelivr.net/npm/xterm@5.3.0/lib/xterm.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/xterm-addon-fit@0.8.0/lib/xterm-addon-fit.min.js"></script>

<script>
const TOKEN_URL    = '{{ route('servers.terminal.token', $server) }}';
const EXECUTOR_WS  = '{{ $executor_ws_url }}';
const CSRF         = document.querySelector('meta[name=csrf-token]')?.content;

let term, fitAddon, ws;

function initTerminal() {
    term = new Terminal({
        cursorBlink: true,
        fontSize: 14,
        fontFamily: '"Fira Code", "Cascadia Code", Menlo, monospace',
        theme: {
            background: '#000000',
            foreground: '#e2e8f0',
            cursor:     '#22d3ee',
            selection:  'rgba(99,102,241,0.3)',
            black:      '#1e293b',
            red:        '#f87171',
            green:      '#4ade80',
            yellow:     '#fbbf24',
            blue:       '#60a5fa',
            magenta:    '#c084fc',
            cyan:       '#22d3ee',
            white:      '#e2e8f0',
            brightBlack:   '#475569',
            brightRed:     '#fca5a5',
            brightGreen:   '#86efac',
            brightYellow:  '#fde68a',
            brightBlue:    '#93c5fd',
            brightMagenta: '#e879f9',
            brightCyan:    '#67e8f9',
            brightWhite:   '#f8fafc',
        },
    });
    fitAddon = new FitAddon.FitAddon();
    term.loadAddon(fitAddon);
    term.open(document.getElementById('terminal'));
    fitAddon.fit();

    window.addEventListener('resize', () => {
        fitAddon.fit();
        if (ws && ws.readyState === WebSocket.OPEN) {
            const dims = fitAddon.proposeDimensions();
            ws.send(JSON.stringify({ type: 'resize', cols: dims.cols, rows: dims.rows }));
        }
    });

    term.onData(data => {
        if (ws && ws.readyState === WebSocket.OPEN) {
            ws.send(JSON.stringify({ type: 'data', data }));
        }
    });
}

async function connectTerminal() {
    setStatus('connecting');
    document.getElementById('term-reconnect').classList.add('hidden');

    // Get one-time token from Laravel
    let token;
    try {
        const res  = await fetch(TOKEN_URL, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' } });
        const data = await res.json();
        if (!res.ok || !data.token) {
            throw new Error(data.message || ('HTTP ' + res.status));
        }
        token = data.token;
    } catch (e) {
        term.writeln('\r\n\x1b[31m✗ Failed to get session token: ' + e.message + '\x1b[0m');
        setStatus('error');
        document.getElementById('term-reconnect').classList.remove('hidden');
        return;
    }

    const wsUrl = EXECUTOR_WS + '/ws/terminal?token=' + encodeURIComponent(token);
    ws = new WebSocket(wsUrl);

    ws.onopen = () => {
        setStatus('connected');
        // Send initial size
        const dims = fitAddon.proposeDimensions();
        ws.send(JSON.stringify({ type: 'resize', cols: dims?.cols || 80, rows: dims?.rows || 24 }));
    };

    ws.onmessage = (e) => {
        try {
            const msg = JSON.parse(e.data);
            if (msg.type === 'output') {
                term.write(msg.data);
            } else if (msg.type === 'error') {
                term.writeln('\r\n\x1b[31m✗ ' + msg.data + '\x1b[0m');
                setStatus('error');
            }
        } catch (_) {
            term.write(e.data);
        }
    };

    ws.onclose = () => {
        term.writeln('\r\n\x1b[33m[Connection closed]\x1b[0m');
        setStatus('disconnected');
        document.getElementById('term-reconnect').classList.remove('hidden');
    };

    ws.onerror = (err) => {
        term.writeln('\r\n\x1b[31m✗ WebSocket error. The SSH terminal service may be down or unreachable — try again or contact whoever runs this StackPilot instance.\x1b[0m');
        setStatus('error');
    };

    // Keep-alive ping
    const ping = setInterval(() => {
        if (ws.readyState === WebSocket.OPEN) {
            ws.send(JSON.stringify({ type: 'ping' }));
        } else {
            clearInterval(ping);
        }
    }, 20000);
}

function setStatus(state) {
    const el = document.getElementById('term-status');
    const map = {
        connecting:   { cls: 'border-amber-500/40 bg-amber-500/10 text-amber-300',   dot: 'bg-amber-400 animate-pulse', label: 'Connecting…' },
        connected:    { cls: 'border-emerald-500/40 bg-emerald-500/10 text-emerald-300', dot: 'bg-emerald-400', label: 'Connected' },
        disconnected: { cls: 'border-slate-700 bg-slate-800 text-slate-400',          dot: 'bg-slate-500',    label: 'Disconnected' },
        error:        { cls: 'border-red-500/40 bg-red-500/10 text-red-300',          dot: 'bg-red-400',      label: 'Error' },
    };
    const s = map[state] || map.disconnected;
    el.className = `inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium ${s.cls}`;
    el.innerHTML = `<span class="h-1.5 w-1.5 rounded-full ${s.dot}"></span>${s.label}`;
}

initTerminal();
connectTerminal();
</script>
@endsection
