@extends('layouts.app')
@section('title', 'Terminal — '.$server->name)

@section('breadcrumb')
    <a href="{{ route('servers.index') }}" class="hidden text-sm text-slate-500 hover:text-slate-300 sm:inline">Servers</a>
    <svg class="mx-1 hidden h-3.5 w-3.5 text-slate-600 sm:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <a href="{{ route('servers.show', $server) }}" class="text-sm text-slate-500 hover:text-slate-300">{{ $server->name }}</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <span class="text-sm text-slate-400">Terminal</span>
@endsection

@section('content')
{{-- Edge to edge on phones: every column of a narrow screen goes to the terminal. --}}
<div id="term-shell" class="-mx-4 -mt-5 flex flex-col sm:mx-0 sm:mt-0" style="height: calc(100dvh - 8rem)">

    {{-- Toolbar --}}
    <div class="mb-2 flex shrink-0 items-center justify-between gap-2 px-3 pt-2 sm:mb-3 sm:px-0 sm:pt-0">
        <h1 class="min-w-0 truncate text-sm font-semibold text-slate-50 sm:text-lg">
            <span class="font-normal text-slate-500">{{ $server->ssh_user }}@</span>{{ $server->name }}
            <span class="ml-1 hidden text-sm font-normal text-slate-600 md:inline">{{ $server->host }}:{{ $server->port }}</span>
        </h1>
        <div class="flex shrink-0 items-center gap-1.5 sm:gap-2">
            <span id="term-status" role="status" aria-live="polite"
                  class="inline-flex items-center gap-1.5 rounded-full border border-amber-500/40 bg-amber-500/10 px-2.5 py-1 text-xs font-medium text-amber-300">
                <span class="h-1.5 w-1.5 rounded-full bg-amber-400 animate-pulse"></span>
                <span class="term-status-label">Connecting…</span>
            </span>
            <button id="term-reconnect" type="button"
                    class="hidden rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-700 transition-colors">
                Reconnect
            </button>
            <a href="{{ route('servers.show', $server) }}" aria-label="Back to server"
               class="rounded-lg border border-slate-700 bg-slate-800 px-2.5 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-700 transition-colors">
                <span class="sm:hidden">←</span><span class="hidden sm:inline">← Server</span>
            </a>
        </div>
    </div>

    {{-- Terminal --}}
    <div id="terminal" class="min-h-0 flex-1 overflow-hidden border-y border-slate-800 bg-black pl-1.5 pt-1 sm:rounded-xl sm:border sm:p-2"></div>

    {{-- Extra keys: what a phone keyboard can't type. Shown on touch screens, toggleable elsewhere. --}}
    <div id="term-keys" class="hidden shrink-0 border-b border-slate-800 bg-slate-900/90 pb-[env(safe-area-inset-bottom)] sm:mt-2 sm:rounded-xl sm:border" aria-label="Terminal keys">
        <div id="term-keys-row" class="flex items-center gap-1.5 overflow-x-auto px-2 py-2 [scrollbar-width:none]"></div>
    </div>

    <div class="mt-2 hidden shrink-0 items-center justify-between text-[11px] text-slate-500 sm:flex">
        <span>Tip: on a phone, tap the terminal to open the keyboard. Ctrl and Alt apply to the next key.</span>
        <button type="button" id="term-keys-toggle" class="rounded px-2 py-1 text-slate-400 hover:bg-slate-800 hover:text-slate-200">Show extra keys</button>
    </div>
</div>

{{-- xterm.js from CDN --}}
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/xterm@5.3.0/css/xterm.min.css">
<script src="https://cdn.jsdelivr.net/npm/xterm@5.3.0/lib/xterm.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/xterm-addon-fit@0.8.0/lib/xterm-addon-fit.min.js"></script>

<style>
    #terminal .xterm, #terminal .xterm-viewport { height: 100%; }
    #terminal .xterm-viewport { overscroll-behavior: contain; }
    .term-key {
        display: inline-flex; flex-shrink: 0; align-items: center; justify-content: center;
        min-width: 2.5rem; height: 2.25rem; padding: 0 .65rem; border-radius: .5rem;
        border: 1px solid rgb(51 65 85); background: rgb(30 41 59); color: rgb(226 232 240);
        font: 500 .8rem/1 ui-monospace, SFMono-Regular, Menlo, monospace;
        user-select: none; -webkit-user-select: none; touch-action: manipulation;
    }
    .term-key:active { background: rgb(51 65 85); }
    .term-key[aria-pressed="true"] { background: rgb(16 185 129 / .2); border-color: rgb(16 185 129 / .6); color: rgb(110 231 183); }
    .term-key-sep { width: 1px; height: 1.5rem; flex-shrink: 0; background: rgb(51 65 85); }
</style>

<script>
(() => {
const TOKEN_URL   = '{{ route('servers.terminal.token', $server) }}';
const EXECUTOR_WS = '{{ $executor_ws_url }}';
const CSRF        = document.querySelector('meta[name=csrf-token]')?.content;

const shell     = document.getElementById('term-shell');
const container = document.getElementById('terminal');
const keysBar   = document.getElementById('term-keys');
const keysRow   = document.getElementById('term-keys-row');
const reconnectBtn = document.getElementById('term-reconnect');
const touch     = window.matchMedia('(pointer: coarse)').matches;
const phone     = window.matchMedia('(max-width: 639.98px)');

const store = {
    get(k) { try { return localStorage.getItem(k); } catch (_) { return null; } },
    set(k, v) { try { localStorage.setItem(k, v); } catch (_) {} },
};

let term, fitAddon, ws, pingTimer;
let lastCols = 0, lastRows = 0;
let manualClose = false;
const mods = { ctrl: false, alt: false };

/* ---------- sizing: fill down to the visible bottom edge, which moves when the phone keyboard opens ---------- */
function sizeShell() {
    const main = shell.closest('main');
    const vv = window.visualViewport;
    const bottom = vv ? vv.height + vv.offsetTop : window.innerHeight;
    const top = shell.getBoundingClientRect().top;
    const pad = main ? parseFloat(getComputedStyle(main).paddingBottom) || 0 : 0;
    const h = Math.max(220, Math.floor(bottom - top - (phone.matches ? 0 : pad)));
    shell.style.height = h + 'px';
}

let fitQueued = false;
function refit() {
    if (fitQueued) return;
    fitQueued = true;
    requestAnimationFrame(() => {
        fitQueued = false;
        sizeShell();
        if (!fitAddon) return;
        try { fitAddon.fit(); } catch (_) { return; }
        sendSize();
    });
}

function sendSize() {
    if (!term || !ws || ws.readyState !== WebSocket.OPEN) return;
    if (term.cols === lastCols && term.rows === lastRows) return;
    lastCols = term.cols; lastRows = term.rows;
    ws.send(JSON.stringify({ type: 'resize', cols: term.cols, rows: term.rows }));
}

/* ---------- terminal ---------- */
function defaultFontSize() {
    const saved = parseInt(store.get('sshship.term.fontSize') || '', 10);
    if (saved >= 9 && saved <= 24) return saved;
    return phone.matches ? 12 : 14;
}

function initTerminal() {
    term = new Terminal({
        cursorBlink: true,
        fontSize: defaultFontSize(),
        fontFamily: '"Fira Code", "Cascadia Code", Menlo, monospace',
        scrollback: 5000,
        theme: {
            background: '#000000',
            foreground: '#e2e8f0',
            cursor:     '#22d3ee',
            selectionBackground: 'rgba(99,102,241,0.35)',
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
    term.open(container);

    // Phone keyboards: no autocorrect / capitalisation mangling what you type into a shell.
    const ta = term.textarea;
    if (ta) {
        ta.setAttribute('autocapitalize', 'off');
        ta.setAttribute('autocorrect', 'off');
        ta.setAttribute('autocomplete', 'off');
        ta.setAttribute('spellcheck', 'false');
        ta.setAttribute('enterkeyhint', 'send');
    }

    term.onData((data) => send(applyModifiers(data)));

    new ResizeObserver(refit).observe(container);
    window.addEventListener('resize', refit);
    window.addEventListener('orientationchange', refit);
    window.visualViewport?.addEventListener('resize', refit);
    window.visualViewport?.addEventListener('scroll', refit);
    shell.closest('main')?.addEventListener('scroll', refit, { passive: true });
    refit();
}

function send(data) {
    if (data && ws && ws.readyState === WebSocket.OPEN) {
        ws.send(JSON.stringify({ type: 'data', data }));
    }
}

/* Sticky Ctrl / Alt from the key bar apply to the next key typed (on the bar or the keyboard). */
function applyModifiers(data) {
    if (!mods.ctrl && !mods.alt) return data;
    let out = data;
    if (mods.ctrl && data.length === 1) {
        const c = data.toLowerCase().charCodeAt(0);
        if (c >= 97 && c <= 122) out = String.fromCharCode(c - 96);   // a-z → ^A-^Z
        else if (data === ' ' || data === '@') out = '\x00';
        else if (data === '[') out = '\x1b';
        else if (data === '\\') out = '\x1c';
        else if (data === ']') out = '\x1d';
        else if (data === '^') out = '\x1e';
        else if (data === '_' || data === '-') out = '\x1f';
        else if (data === '?') out = '\x7f';
    }
    if (mods.alt) out = '\x1b' + out;
    setMod('ctrl', false);
    setMod('alt', false);
    return out;
}

function setMod(name, on) {
    mods[name] = on;
    keysRow.querySelector(`[data-mod="${name}"]`)?.setAttribute('aria-pressed', on ? 'true' : 'false');
}

/* ---------- extra keys ---------- */
const arrow = (c) => () => (term.modes?.applicationCursorKeysMode ? '\x1bO' : '\x1b[') + c;
const KEYS = [
    { label: 'Esc', seq: '\x1b' },
    { label: 'Tab', seq: '\t' },
    { label: 'Ctrl', mod: 'ctrl' },
    { label: 'Alt', mod: 'alt' },
    { sep: true },
    { label: '←', seq: arrow('D'), repeat: true, aria: 'Left' },
    { label: '↑', seq: arrow('A'), repeat: true, aria: 'Up' },
    { label: '↓', seq: arrow('B'), repeat: true, aria: 'Down' },
    { label: '→', seq: arrow('C'), repeat: true, aria: 'Right' },
    { sep: true },
    { label: '^C', seq: '\x03', aria: 'Control C' },
    { label: '^D', seq: '\x04', aria: 'Control D' },
    { label: '^R', seq: '\x12', aria: 'Control R, search history' },
    { sep: true },
    { label: '|', seq: '|' }, { label: '~', seq: '~' }, { label: '/', seq: '/' }, { label: '-', seq: '-' },
    { label: '$', seq: '$' }, { label: '&', seq: '&' }, { label: '>', seq: '>' },
    { sep: true },
    { label: 'Home', seq: '\x1b[H' }, { label: 'End', seq: '\x1b[F' },
    { label: 'PgUp', seq: '\x1b[5~' }, { label: 'PgDn', seq: '\x1b[6~' },
    { sep: true },
    { label: 'Paste', action: 'paste' },
    { label: 'A−', action: 'font-down', aria: 'Smaller text' },
    { label: 'A+', action: 'font-up', aria: 'Larger text' },
    { label: '⌨', action: 'keyboard', aria: 'Show or hide keyboard' },
];

function buildKeys() {
    for (const k of KEYS) {
        if (k.sep) { keysRow.insertAdjacentHTML('beforeend', '<span class="term-key-sep" aria-hidden="true"></span>'); continue; }
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'term-key';
        b.textContent = k.label;
        if (k.aria) b.setAttribute('aria-label', k.aria);
        if (k.mod) { b.dataset.mod = k.mod; b.setAttribute('aria-pressed', 'false'); }
        wireKey(b, k);
        keysRow.appendChild(b);
    }
}

function wireKey(btn, key) {
    let hadFocus = false, repeatDelay, repeatTimer, repeated = false;
    const stop = () => { clearTimeout(repeatDelay); clearInterval(repeatTimer); };

    // Keep focus in the terminal so tapping a key doesn't close the phone keyboard.
    btn.addEventListener('mousedown', (e) => e.preventDefault());
    btn.addEventListener('pointerdown', () => {
        hadFocus = document.activeElement === term.textarea;
        repeated = false;
        if (key.repeat) {
            repeatDelay = setTimeout(() => {
                repeatTimer = setInterval(() => { repeated = true; press(key); }, 70);
            }, 400);
        }
    });
    ['pointerup', 'pointercancel', 'pointerleave'].forEach((ev) => btn.addEventListener(ev, stop));
    btn.addEventListener('click', () => {
        stop();
        if (!repeated) press(key);
        if (hadFocus && key.action !== 'keyboard') term.focus();
    });
}

async function press(key) {
    if (key.mod) { setMod(key.mod, !mods[key.mod]); return; }
    if (key.action === 'paste') {
        try {
            const text = await navigator.clipboard.readText();
            if (text) term.paste(text);
        } catch (_) {
            term.writeln('\r\n\x1b[33mPaste blocked by the browser. Long-press the terminal and choose Paste instead.\x1b[0m');
        }
        return;
    }
    if (key.action === 'font-up' || key.action === 'font-down') {
        const size = Math.min(24, Math.max(9, term.options.fontSize + (key.action === 'font-up' ? 1 : -1)));
        term.options.fontSize = size;
        store.set('sshship.term.fontSize', String(size));
        refit();
        return;
    }
    if (key.action === 'keyboard') {
        if (document.activeElement === term.textarea) term.blur(); else term.focus();
        return;
    }
    const seq = typeof key.seq === 'function' ? key.seq() : key.seq;
    send(applyModifiers(seq));
}

function setKeysVisible(on) {
    keysBar.classList.toggle('hidden', !on);
    document.getElementById('term-keys-toggle').textContent = on ? 'Hide extra keys' : 'Show extra keys';
    store.set('sshship.term.keys', on ? '1' : '0');
    refit();
}

/* ---------- connection ---------- */
async function connectTerminal() {
    clearInterval(pingTimer);
    manualClose = false;
    setStatus('connecting');
    reconnectBtn.classList.add('hidden');

    let token;
    try {
        const res  = await fetch(TOKEN_URL, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' } });
        const data = await res.json();
        if (!res.ok || !data.token) throw new Error(data.message || ('HTTP ' + res.status));
        token = data.token;
    } catch (e) {
        term.writeln('\r\n\x1b[31m✗ Failed to get session token: ' + e.message + '\x1b[0m');
        setStatus('error');
        reconnectBtn.classList.remove('hidden');
        return;
    }

    ws = new WebSocket(EXECUTOR_WS + '/ws/terminal?token=' + encodeURIComponent(token));
    lastCols = lastRows = 0;

    ws.onopen = () => {
        setStatus('connected');
        refit();
        sendSize();
        pingTimer = setInterval(() => {
            if (ws.readyState === WebSocket.OPEN) ws.send(JSON.stringify({ type: 'ping' }));
        }, 20000);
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
        clearInterval(pingTimer);
        if (manualClose) return;
        term.writeln('\r\n\x1b[33m[Connection closed]\x1b[0m');
        setStatus('disconnected');
        reconnectBtn.classList.remove('hidden');
    };

    ws.onerror = () => {
        term.writeln('\r\n\x1b[31m✗ WebSocket error. The SSH terminal service may be down or unreachable — try again or contact whoever runs this sshship instance.\x1b[0m');
        setStatus('error');
    };
}

function setStatus(state) {
    const el = document.getElementById('term-status');
    const map = {
        connecting:   { cls: 'border-amber-500/40 bg-amber-500/10 text-amber-300',       dot: 'bg-amber-400 animate-pulse', label: 'Connecting…' },
        connected:    { cls: 'border-emerald-500/40 bg-emerald-500/10 text-emerald-300', dot: 'bg-emerald-400',             label: 'Connected' },
        disconnected: { cls: 'border-slate-700 bg-slate-800 text-slate-400',             dot: 'bg-slate-500',               label: 'Disconnected' },
        error:        { cls: 'border-red-500/40 bg-red-500/10 text-red-300',             dot: 'bg-red-400',                 label: 'Error' },
    };
    const s = map[state] || map.disconnected;
    el.dataset.state = state;
    el.className = `inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium ${s.cls}`;
    // On phones the dot alone carries the state; the label stays for screen readers.
    el.innerHTML = `<span class="h-1.5 w-1.5 rounded-full ${s.dot}"></span><span class="term-status-label sr-only sm:not-sr-only">${s.label}</span>`;
}

/* Phones drop WebSockets when the tab is backgrounded: reconnect when the user comes back. */
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState !== 'visible' || !ws) return;
    if (ws.readyState === WebSocket.CLOSED || ws.readyState === WebSocket.CLOSING) {
        term.writeln('\r\n\x1b[36m[Reconnecting…]\x1b[0m');
        connectTerminal();
    }
});
window.addEventListener('pagehide', () => { manualClose = true; ws?.close(); });

reconnectBtn.addEventListener('click', connectTerminal);
document.getElementById('term-keys-toggle').addEventListener('click', () => setKeysVisible(keysBar.classList.contains('hidden')));

initTerminal();
buildKeys();
const savedKeys = store.get('sshship.term.keys');
setKeysVisible(savedKeys === null ? (touch || phone.matches) : savedKeys === '1');
connectTerminal();
})();
</script>
@endsection
