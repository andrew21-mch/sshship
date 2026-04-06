@extends('layouts.app')
@section('title', 'Log viewer — '.$server->name)

@section('breadcrumb')
    <a href="{{ route('servers.index') }}" class="text-sm text-slate-500 hover:text-slate-300">Servers</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <a href="{{ route('servers.show', $server) }}" class="text-sm text-slate-500 hover:text-slate-300">{{ $server->name }}</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <span class="text-sm text-slate-400">Logs</span>
@endsection

@section('content')
<div class="w-full space-y-4">

    {{-- Controls --}}
    <div class="flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-48 space-y-1.5">
            <label class="text-xs font-medium text-slate-400">Log file path</label>
            <div class="flex gap-2">
                <input id="log-file" type="text" value="/var/log/syslog"
                       list="log-presets"
                       class="flex-1 rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 transition">
                <datalist id="log-presets">
                    <option value="/var/log/syslog">
                    <option value="/var/log/nginx/error.log">
                    <option value="/var/log/nginx/access.log">
                    <option value="/var/log/auth.log">
                    <option value="/var/log/dpkg.log">
                    <option value="/var/log/mysql/error.log">
                    <option value="/var/log/postgresql/postgresql-main.log">
                    <option value="/var/log/php8.2-fpm.log">
                </datalist>
            </div>
        </div>
        <div class="space-y-1.5">
            <label class="text-xs font-medium text-slate-400">Lines</label>
            <select id="log-lines" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2.5 text-sm text-slate-50 outline-none focus:border-indigo-500 appearance-none">
                <option value="50">50</option>
                <option value="100" selected>100</option>
                <option value="200">200</option>
                <option value="500">500</option>
            </select>
        </div>
        <div class="flex gap-2">
            <button id="log-fetch-btn" onclick="fetchLogs()"
                    class="rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-500 transition-colors">
                Fetch logs
            </button>
            <button id="log-follow-btn" onclick="toggleFollow()"
                    class="rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-sm font-semibold text-slate-300 hover:bg-slate-700 transition-colors">
                Auto-refresh: Off
            </button>
            <button onclick="clearLogs()"
                    class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-2.5 text-sm text-slate-400 hover:text-slate-200 hover:bg-slate-700 transition-colors">
                Clear
            </button>
        </div>
    </div>

    {{-- Status bar --}}
    <div class="flex items-center justify-between text-[11px]">
        <span id="log-status" class="text-slate-500">Ready. Select a file and click Fetch.</span>
        <div class="flex items-center gap-2">
            <label class="flex items-center gap-1.5 cursor-pointer">
                <input type="checkbox" id="log-scroll-bottom" checked class="h-3.5 w-3.5 rounded border-slate-600 bg-slate-800 text-indigo-500">
                <span class="text-slate-500">Auto-scroll</span>
            </label>
        </div>
    </div>

    {{-- Log output --}}
    <div id="log-output"
         class="rounded-xl border border-slate-800 bg-slate-950 font-mono text-[11px] text-slate-300 leading-relaxed overflow-y-auto"
         style="height: calc(100vh - 18rem); min-height: 300px">
        <div class="px-4 py-3 text-slate-600 text-center">No logs loaded yet.</div>
    </div>

</div>

<script>
const STREAM_BASE = '{{ route('servers.logs.stream', $server) }}';
const CSRF        = document.querySelector('meta[name=csrf-token]')?.content;

let followInterval = null;

function setStatus(msg) {
    document.getElementById('log-status').textContent = msg;
}

async function fetchLogs() {
    const file   = document.getElementById('log-file').value.trim();
    const lines  = document.getElementById('log-lines').value;
    if (!file) return;

    const btn = document.getElementById('log-fetch-btn');
    btn.disabled = true;
    btn.textContent = 'Fetching…';
    setStatus('Fetching '+file+'…');

    try {
        const res  = await fetch(STREAM_BASE + '?file=' + encodeURIComponent(file) + '&lines=' + lines, {
            headers: { Accept: 'text/event-stream' },
        });
        if (!res.ok) {
            setStatus('Error: ' + res.statusText);
            return;
        }
        const text = await res.text();
        // Parse SSE data line
        const match = text.match(/^data: (.+)$/m);
        if (!match) {
            setStatus('No data received.');
            return;
        }
        const data = JSON.parse(match[1]);
        renderLogs(data.lines || '');
        setStatus('Loaded ' + lines + ' lines from ' + file + ' — ' + new Date().toLocaleTimeString());
    } catch (e) {
        setStatus('Error: ' + e.message);
    }

    btn.disabled = false;
    btn.textContent = 'Fetch logs';
}

function renderLogs(raw) {
    const output = document.getElementById('log-output');
    const lines  = raw.split('\n');

    const colorize = (line) => {
        // Simple ANSI-like coloring for common patterns
        if (/error|CRIT|crit|fatal|FATAL|EMERG/i.test(line))
            return `<span class="text-red-400">${esc(line)}</span>`;
        if (/warn|WARNING/i.test(line))
            return `<span class="text-amber-400">${esc(line)}</span>`;
        if (/info|INFO|notice/i.test(line))
            return `<span class="text-slate-300">${esc(line)}</span>`;
        if (/debug|DEBUG/i.test(line))
            return `<span class="text-slate-500">${esc(line)}</span>`;
        return `<span>${esc(line)}</span>`;
    };

    output.innerHTML = '<div class="px-4 py-3 space-y-0.5">'
        + lines.map(colorize).join('<br>')
        + '</div>';

    if (document.getElementById('log-scroll-bottom').checked) {
        output.scrollTop = output.scrollHeight;
    }
}

function esc(s) {
    return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

function clearLogs() {
    document.getElementById('log-output').innerHTML =
        '<div class="px-4 py-3 text-slate-600 text-center">Cleared.</div>';
    setStatus('Cleared.');
}

function toggleFollow() {
    const btn = document.getElementById('log-follow-btn');
    if (followInterval) {
        clearInterval(followInterval);
        followInterval = null;
        btn.textContent = 'Auto-refresh: Off';
        btn.className = btn.className.replace('bg-indigo-600 text-white', 'border border-slate-700 bg-slate-800 text-slate-300');
    } else {
        followInterval = setInterval(fetchLogs, 5000);
        btn.textContent = 'Auto-refresh: On (5s)';
        btn.className = btn.className.replace('border border-slate-700 bg-slate-800 text-slate-300', 'bg-indigo-600 text-white');
        fetchLogs();
    }
}

// Allow Enter in the file input to trigger fetch
document.getElementById('log-file').addEventListener('keydown', e => {
    if (e.key === 'Enter') fetchLogs();
});
</script>
@endsection
