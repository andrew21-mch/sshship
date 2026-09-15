// ── PM2 UI (executor / SSH) ───────────────────────────────────────────────────
let pm2Processes = [];
let pm2Stream = null;

function pm2SetMsg(text, kind = 'info') {
    const el = document.getElementById('pm2-msg');
    if (!el) return;
    el.classList.remove('hidden');
    el.className = 'text-xs ' + (kind === 'error' ? 'text-red-300' : kind === 'ok' ? 'text-emerald-300' : 'text-slate-400');
    el.textContent = text;
}

function pm2Render() {
    const sel = document.getElementById('pm2-process');
    const tbody = document.getElementById('pm2-table');
    if (!sel || !tbody) return;

    sel.innerHTML = '';
    if (!pm2Processes.length) {
        sel.innerHTML = '<option value="">No processes</option>';
    } else {
        pm2Processes.forEach(p => {
            const opt = document.createElement('option');
            opt.value = p.name || String(p.id ?? '');
            opt.textContent = (p.name || 'process') + (p.status ? ` — ${p.status}` : '');
            sel.appendChild(opt);
        });
    }

    tbody.innerHTML = '';
    if (!pm2Processes.length) {
        tbody.innerHTML = '<tr><td class="px-3 py-3 text-slate-500" colspan="6">No PM2 processes found.</td></tr>';
        return;
    }

    pm2Processes.forEach(p => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-slate-800/20';
        const status = (p.status || '').toLowerCase();
        const statusColor = status === 'online' ? 'text-emerald-300' : (status === 'stopped' || status === 'errored' ? 'text-red-300' : 'text-slate-400');
        const cpu = p.cpu != null ? `${p.cpu}%` : '—';
        tr.innerHTML = `
            <td class="px-3 py-2 text-slate-200 font-mono">${p.name || '—'}</td>
            <td class="px-3 py-2 text-slate-500 hidden md:table-cell">${p.id ?? '—'}</td>
            <td class="px-3 py-2 ${statusColor}">${p.status || '—'}</td>
            <td class="px-3 py-2 text-slate-500 hidden lg:table-cell">${cpu}</td>
            <td class="px-3 py-2 text-slate-500 hidden lg:table-cell">${p.memory || '—'}</td>
            <td class="px-3 py-2 text-slate-500 hidden xl:table-cell">${p.restarts ?? '—'}</td>
        `;
        tbody.appendChild(tr);
    });
}

async function pm2Refresh() {
    pm2SetMsg('Loading PM2 processes…');
    try {
        const res = await fetch('{{ route('servers.pm2.processes', $server) }}', { headers: { 'Accept': 'application/json' }, signal: AbortSignal.timeout(15000) });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            pm2SetMsg(data.message || 'Failed to load processes.', 'error');
            return;
        }
        if (data.pm2 === false) {
            pm2Processes = [];
            pm2Render();
            pm2SetMsg('PM2 is not installed on this server.', 'error');
            return;
        }
        pm2Processes = data.items || [];
        if (typeof monitoringDiscovered !== 'undefined') {
            monitoringDiscovered = monitoringDiscovered || { docker: { items: [] }, pm2: { items: [] } };
            monitoringDiscovered.pm2 = { installed: true, items: pm2Processes };
        }
        if (typeof logAlertRefreshTargets === 'function') logAlertRefreshTargets();
        pm2Render();
        pm2SetMsg(`Loaded ${pm2Processes.length} process(es).`, 'ok');
    } catch {
        pm2SetMsg('Failed to load processes.', 'error');
    }
}

async function pm2LoadLogs() {
    const sel = document.getElementById('pm2-process');
    const lines = document.getElementById('pm2-lines');
    const filter = document.getElementById('pm2-filter');
    const dl = document.getElementById('pm2-download');
    const out = document.getElementById('pm2-logs');
    if (!sel || !lines || !out) return;
    if (!sel.value) {
        pm2SetMsg('Pick a process first.', 'error');
        return;
    }
    out.classList.remove('hidden');
    out.textContent = 'Loading logs…';
    try {
        const url = new URL('{{ route('servers.pm2.logs', $server) }}', window.location.origin);
        url.searchParams.set('process', sel.value);
        url.searchParams.set('lines', lines.value || '200');
        if (filter && filter.value) url.searchParams.set('filter', filter.value);
        const res = await fetch(url.toString(), { headers: { 'Accept': 'application/json' }});
        const data = await res.json();
        if (!res.ok || !data.ok) {
            out.textContent = data.message || 'Failed to load logs.';
            return;
        }
        out.textContent = data.logs || '';
        if (dl) {
            const dlUrl = new URL('{{ route('servers.pm2.logs.download', $server) }}', window.location.origin);
            dlUrl.searchParams.set('process', sel.value);
            dlUrl.searchParams.set('lines', lines.value || '500');
            if (filter && filter.value) dlUrl.searchParams.set('filter', filter.value);
            dl.href = dlUrl.toString();
        }
    } catch {
        out.textContent = 'Failed to load logs.';
    }
}

function pm2ToggleStream() {
    const sel = document.getElementById('pm2-process');
    const lines = document.getElementById('pm2-lines');
    const out = document.getElementById('pm2-logs');
    if (!sel || !lines || !out) return;

    if (pm2Stream) {
        pm2Stream.close();
        pm2Stream = null;
        pm2SetMsg('Live stream stopped.', 'info');
        return;
    }
    if (!sel.value) {
        pm2SetMsg('Pick a process first.', 'error');
        return;
    }

    out.classList.remove('hidden');
    out.textContent = '';
    pm2SetMsg('Starting live stream…');

    const url = new URL('{{ route('servers.pm2.logs.stream', $server) }}', window.location.origin);
    url.searchParams.set('process', sel.value);
    url.searchParams.set('lines', lines.value || '200');
    pm2Stream = new EventSource(url.toString());

    pm2Stream.addEventListener('info', (e) => {
        pm2SetMsg(e.data || 'Streaming…', 'ok');
    });
    pm2Stream.addEventListener('data', (e) => {
        out.textContent += (e.data ?? '') + "\n";
        out.scrollTop = out.scrollHeight;
    });
    pm2Stream.addEventListener('error', () => {
        pm2SetMsg('Live stream error (check executor).', 'error');
        pm2Stream?.close();
        pm2Stream = null;
    });
}
