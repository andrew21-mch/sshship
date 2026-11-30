@extends('layouts.file-browser')
@section('title', $title)

@section('file-browser-title')
{{ $server->name }} — Files
@endsection

@section('content')
<div class="flex flex-col flex-1 min-h-0 gap-2 px-4 pb-3">
    <div class="shrink-0 flex flex-col sm:flex-row sm:flex-wrap sm:items-center sm:justify-between gap-2 text-xs text-slate-400">
        <p class="text-slate-500">
            Browse and edit only under the allowed roots on
            <span class="text-slate-400 font-mono">{{ $server->ssh_user.'@'.$server->host }}</span>.
        </p>
        <div class="flex flex-wrap gap-2">
            @foreach($allowedRoots as $r)
                <button type="button" onclick="goRoot(@js($r))"
                        class="rounded-lg border border-slate-700 bg-slate-800/60 px-3 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-800 transition-colors">
                    {{ $r }}
                </button>
            @endforeach
        </div>
    </div>

    <div id="flash-err" class="hidden shrink-0 rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300"></div>
    <div id="flash-ok" class="hidden shrink-0 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300"></div>

    <div class="flex flex-col flex-1 min-h-0 rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="shrink-0 border-b border-slate-800 px-4 py-2 flex flex-wrap items-center gap-2 text-xs">
            <span class="text-slate-500 shrink-0">Jump:</span>
            @foreach(['/', '/home', '/etc', '/opt', '/var', '/srv', '/var/log'] as $jump)
                <button type="button" onclick="goPath(@js($jump))"
                        class="rounded border border-slate-700/80 px-2 py-1 font-mono text-slate-400 hover:bg-slate-800 hover:text-slate-200 transition-colors">{{ $jump }}</button>
            @endforeach
        </div>
        <div id="breadcrumbs" class="shrink-0 border-b border-slate-800 px-4 py-2 flex flex-wrap items-center gap-1 text-sm font-mono text-slate-400 min-h-[2.25rem]"></div>
        <div class="shrink-0 border-b border-slate-800 px-4 py-3 flex flex-wrap items-center gap-2">
            <span class="text-xs text-slate-500 shrink-0">Path</span>
            <input id="path-input" type="text" value="{{ $initialPath }}"
                   class="flex-1 min-w-[12rem] rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm font-mono text-slate-200 outline-none focus:border-emerald-500">
            <button type="button" onclick="loadList()"
                    class="rounded-lg bg-sky-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-sky-400 transition-colors">Open</button>
            <button type="button" onclick="loadList(true)"
                    class="rounded-lg border border-slate-700 px-4 py-2 text-xs font-medium text-slate-300 hover:bg-slate-800 transition-colors">Refresh</button>
            <input type="file" id="upload-input" class="hidden">
            <button type="button" onclick="document.getElementById('upload-input').click()"
                    class="rounded-lg border border-slate-700 px-4 py-2 text-xs font-medium text-slate-300 hover:bg-slate-800 transition-colors">
                Upload…
            </button>
            <button type="button" onclick="toggleNewFolderBar(true)"
                    class="rounded-lg border border-slate-700 px-4 py-2 text-xs font-medium text-slate-300 hover:bg-slate-800 transition-colors">
                New folder
            </button>
        </div>
        <div id="new-folder-bar" class="hidden shrink-0 border-b border-slate-800 px-4 py-2 flex flex-wrap items-center gap-2 bg-slate-950/40">
            <span class="text-xs text-slate-500 shrink-0">Folder name</span>
            <input type="text" id="new-folder-input" placeholder="my-folder"
                   class="flex-1 min-w-[8rem] max-w-md rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-sm font-mono text-slate-200 outline-none focus:border-emerald-500"
                   autocomplete="off" spellcheck="false">
            <button type="button" onclick="submitNewFolder()"
                    class="btn-primary-sm">Create</button>
            <button type="button" onclick="toggleNewFolderBar(false)"
                    class="rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-400 hover:bg-slate-800 transition-colors">Cancel</button>
        </div>

        <div class="grid lg:grid-cols-2 flex-1 min-h-0 divide-y lg:divide-y-0 lg:divide-x divide-slate-800">
            <div class="flex min-w-0 flex-col min-h-0 p-4 lg:min-h-0">
                <p class="shrink-0 text-xs font-medium text-slate-500 uppercase tracking-wider mb-2">Folders &amp; files <span id="open-hint" class="text-slate-600 font-normal normal-case">(double-click to open)</span></p>
                <ul id="dir-list" class="text-sm font-mono space-y-1 flex-1 min-h-0 overflow-y-auto">
                    <li class="text-slate-500">Loading…</li>
                </ul>
            </div>
            <div class="flex min-w-0 flex-col min-h-0 p-4 lg:min-h-0">
                <div class="shrink-0 flex flex-wrap items-center justify-between gap-2 mb-2">
                    <p class="text-xs font-medium text-slate-500 uppercase tracking-wider">Editor</p>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" id="download-btn" onclick="downloadCurrentFile()" disabled
                                class="rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-800 transition-colors disabled:opacity-40 disabled:pointer-events-none">
                            Download
                        </button>
                        <button type="button" id="save-btn" onclick="saveFile()" disabled
                                class="btn-primary-sm disabled:opacity-40 disabled:pointer-events-none">
                            Save
                        </button>
                    </div>
                </div>
                <p id="editor-hint" class="shrink-0 text-xs text-slate-500 mb-2">Select a file to edit.</p>
                <textarea id="editor" disabled
                          class="flex-1 min-h-[12rem] w-full rounded-lg border border-slate-700 bg-slate-950 p-3 text-sm font-mono text-slate-200 outline-none focus:border-emerald-500 resize-none overflow-y-auto"
                          spellcheck="false"></textarea>
            </div>
        </div>
    </div>

    <p class="shrink-0 text-xs text-slate-600">
        Need different folders exposed here? Ask whoever hosts or administers this sshship instance.
        @if($limits->can('ssh_terminal'))
            Full shell: <a href="{{ route('servers.terminal', $server) }}" class="text-emerald-400 hover:underline">Terminal</a>.
        @endif
    </p>
</div>

<script>
const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
// Touch screens can't double-click reliably: one tap opens there.
const OPEN_EVENT = window.matchMedia('(pointer: coarse)').matches ? 'onclick' : 'ondblclick';
const OPEN_HINT = OPEN_EVENT === 'onclick' ? 'tap to open' : 'double-click to open';
let currentFile = null;
/** @type {{ name: string, type: string, size: number } | null} */
let pendingInlineRename = null; // reopen rename after list refresh when switching from another row

function normalizePath(p) {
    if (p == null || typeof p !== 'string') return '/';
    p = p.trim().replace(/\u0000/g, '');
    if (!p.startsWith('/')) return '/';
    p = p.replace(/\/+/g, '/');
    if (p.length > 1) p = p.replace(/\/+$/, '');
    return p || '/';
}

function goPath(p) {
    document.getElementById('path-input').value = normalizePath(p);
    currentFile = null;
    document.getElementById('save-btn').disabled = true;
    document.getElementById('download-btn').disabled = true;
    document.getElementById('editor').disabled = true;
    document.getElementById('editor').value = '';
    document.getElementById('editor-hint').textContent = 'Select a file to edit.';
    loadList();
}

function renderBreadcrumbs(absPath) {
    const el = document.getElementById('breadcrumbs');
    el.innerHTML = '';
    const path = normalizePath(absPath);
    const segments = path === '/' ? [] : path.split('/').filter(Boolean);
    const mkBtn = (label, target, isLast) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.textContent = label;
        b.className = isLast
            ? 'px-1.5 py-0.5 rounded text-slate-200 font-medium'
            : 'px-1.5 py-0.5 rounded text-emerald-400 hover:text-emerald-300 hover:underline';
        if (!isLast) {
            b.onclick = () => { document.getElementById('path-input').value = target; loadList(); };
        }
        return b;
    };
    el.appendChild(mkBtn('/', '/', segments.length === 0));
    let acc = '';
    segments.forEach((seg, i) => {
        acc += '/' + seg;
        const isLast = i === segments.length - 1;
        const slash = document.createElement('span');
        slash.textContent = '/';
        slash.className = 'text-slate-600 select-none';
        el.appendChild(slash);
        el.appendChild(mkBtn(seg, acc, isLast));
    });
}

function showErr(msg) {
    const el = document.getElementById('flash-err');
    el.textContent = msg;
    el.classList.remove('hidden');
    document.getElementById('flash-ok').classList.add('hidden');
}
function showOk(msg) {
    const el = document.getElementById('flash-ok');
    el.textContent = msg;
    el.classList.remove('hidden');
    document.getElementById('flash-err').classList.add('hidden');
}
function clearFlash() {
    document.getElementById('flash-err').classList.add('hidden');
    document.getElementById('flash-ok').classList.add('hidden');
}

function joinPath(dir, name) {
    const d = normalizePath(dir);
    if (d === '/') return '/' + name;
    return d + '/' + name;
}

function parentPath(p) {
    if (p === '/' || !p) return '/';
    const n = p.replace(/\/+$/, '');
    const i = n.lastIndexOf('/');
    if (i <= 0) return '/';
    return n.slice(0, i) || '/';
}

function goRoot(r) {
    document.getElementById('path-input').value = normalizePath(r);
    currentFile = null;
    document.getElementById('save-btn').disabled = true;
    document.getElementById('download-btn').disabled = true;
    document.getElementById('editor').disabled = true;
    document.getElementById('editor').value = '';
    document.getElementById('editor-hint').textContent = 'Select a file to edit.';
    loadList();
}

async function loadList(silent) {
    clearFlash();
    if (!silent) {
        currentFile = null;
        document.getElementById('save-btn').disabled = true;
        document.getElementById('download-btn').disabled = true;
        document.getElementById('editor').disabled = true;
        document.getElementById('editor').value = '';
        document.getElementById('editor-hint').textContent = 'Select a file to edit.';
    }
    const pathInput = document.getElementById('path-input');
    const path = normalizePath(pathInput.value);
    pathInput.value = path;
    renderBreadcrumbs(path);
    const ul = document.getElementById('dir-list');
    if (!silent) ul.innerHTML = '<li class="text-slate-500">Loading…</li>';
    try {
        const url = new URL(@json(route('servers.files.list', $server)));
        url.searchParams.set('path', path);
        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
        const data = await res.json();
        if (typeof data.path === 'string') {
            pathInput.value = normalizePath(data.path);
            renderBreadcrumbs(pathInput.value);
        }
        if (!data.ok) {
            ul.innerHTML = '<li class="text-red-400">' + (data.message || 'Failed to list') + '</li>';
            return;
        }
        ul.innerHTML = '';
        const up = parentPath(pathInput.value);
        if (pathInput.value !== '/' && pathInput.value !== '') {
            const li = document.createElement('li');
            li.innerHTML = '<button type="button" title="Go up" class="text-left w-full py-2 sm:py-1 px-2 rounded hover:bg-slate-800 text-slate-400">..</button>';
            li.querySelector('button')[OPEN_EVENT] = () => {
                pathInput.value = up;
                loadList();
            };
            ul.appendChild(li);
        }
        for (const e of data.entries || []) {
            ul.appendChild(buildEntryRow(e, pathInput.value));
        }
        if (pendingInlineRename) {
            const pr = pendingInlineRename;
            pendingInlineRename = null;
            const row = findEntryRowByName(ul, pr.name);
            if (row) {
                beginInlineRename(row, pr, pathInput.value);
            }
        }
        if ((data.entries || []).length === 0) {
            ul.insertAdjacentHTML('beforeend', '<li class="text-slate-600 py-2">Nothing readable here (empty or permission denied).</li>');
        }
    } catch (err) {
        ul.innerHTML = '<li class="text-red-400">Request failed</li>';
    }
}

function findEntryRowByName(ul, name) {
    for (const li of ul.querySelectorAll('li[data-sp-entry-name]')) {
        if (li.dataset.spEntryName === name) {
            return li;
        }
    }
    return null;
}

function buildEntryRow(e, dirPath) {
    const li = document.createElement('li');
    li.className = 'flex items-center gap-2 rounded hover:bg-slate-800/40 pr-1';
    li.dataset.spEntryName = e.name;

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'flex-1 min-w-0 truncate text-left py-2 sm:py-1 px-2 rounded ' +
        (e.type === 'd' ? 'text-sky-300' : e.type === 'l' ? 'text-amber-300' : 'text-slate-200');
    const icon = e.type === 'd' ? '📁 ' : e.type === 'l' ? '↪ ' : '📄 ';
    btn.textContent = icon + e.name + (e.type === 'f' && e.size ? '  (' + e.size + ' B)' : '');
    btn.title = OPEN_HINT;
    btn[OPEN_EVENT] = () => {
        if (li.hasAttribute('data-inline-rename')) {
            return;
        }
        const full = joinPath(dirPath, e.name);
        if (e.type === 'd') {
            document.getElementById('path-input').value = full;
            loadList();
        } else if (e.type === 'f' || e.type === 'l') {
            openFile(full);
        } else {
            document.getElementById('path-input').value = full;
            loadList();
        }
    };

    const acts = document.createElement('span');
    acts.className = 'shrink-0 flex items-center gap-0.5';
    const mkAct = (label, cls, onClick) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.textContent = label;
        b.className = 'text-[11px] sm:text-[10px] font-medium px-2 py-1.5 sm:px-1.5 sm:py-0.5 rounded ' + cls;
        b.onclick = (ev) => { ev.stopPropagation(); onClick(); };
        return b;
    };
    acts.appendChild(mkAct('Rename', 'text-slate-500 hover:text-sky-300 hover:bg-slate-800', () => {
        const other = document.querySelector('#dir-list li[data-inline-rename]');
        if (other && other !== li) {
            pendingInlineRename = { name: e.name, type: e.type, size: e.size || 0 };
            loadList(true);
            return;
        }
        beginInlineRename(li, e, dirPath);
    }));
    acts.appendChild(mkAct('Delete', 'text-slate-500 hover:text-red-400 hover:bg-slate-800', () => deleteEntry(e.name, e.type)));

    li.appendChild(btn);
    li.appendChild(acts);
    return li;
}

function beginInlineRename(li, e, dirPath) {
    const from = joinPath(dirPath, e.name);
    li.setAttribute('data-inline-rename', '1');
    li.replaceChildren();

    const wrap = document.createElement('div');
    wrap.className = 'flex flex-1 min-w-0 items-center gap-2 py-1 pl-2 pr-1';

    const icon = e.type === 'd' ? '📁' : e.type === 'l' ? '↪' : '📄';
    const iconEl = document.createElement('span');
    iconEl.className = 'shrink-0 text-slate-500 text-sm w-6 text-center select-none';
    iconEl.textContent = icon;
    iconEl.setAttribute('aria-hidden', 'true');

    const input = document.createElement('input');
    input.type = 'text';
    input.value = e.name;
    input.autocomplete = 'off';
    input.spellcheck = false;
    input.className =
        'flex-1 min-w-0 rounded border border-sky-500/60 bg-slate-950 px-2 py-1 text-sm font-mono text-slate-200 outline-none focus:border-sky-400 focus:ring-1 focus:ring-sky-500/40';

    const saveBtn = document.createElement('button');
    saveBtn.type = 'button';
    saveBtn.textContent = 'Save';
    saveBtn.className =
        'shrink-0 rounded bg-sky-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-sky-500 transition-colors';

    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.textContent = 'Cancel';
    cancelBtn.className =
        'shrink-0 rounded border border-slate-600 px-2.5 py-1 text-[11px] font-medium text-slate-300 hover:bg-slate-800 transition-colors';

    const cancel = () => {
        li.removeAttribute('data-inline-rename');
        loadList(true);
    };

    const doSave = async () => {
        const nn = input.value.trim().replace(/\u0000/g, '');
        if (!nn || nn.includes('/') || nn === '.' || nn === '..') {
            showErr('Invalid name.');
            return;
        }
        if (nn === e.name) {
            cancel();
            return;
        }
        const to = joinPath(dirPath, nn);
        clearFlash();
        saveBtn.disabled = true;
        try {
            const res = await fetch(@json(route('servers.files.rename', $server)), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF,
                },
                body: JSON.stringify({ from, to }),
            });
            const data = await res.json();
            if (data.ok) {
                showOk('Renamed.');
                li.removeAttribute('data-inline-rename');
                if (currentFile === from) {
                    currentFile = to;
                    document.getElementById('editor-hint').textContent = to;
                }
                loadList(true);
            } else {
                showErr(data.message || 'Rename failed');
            }
        } catch {
            showErr('Rename failed');
        } finally {
            saveBtn.disabled = false;
        }
    };

    saveBtn.onclick = () => doSave();
    cancelBtn.onclick = () => cancel();
    input.addEventListener('keydown', (ev) => {
        if (ev.key === 'Enter') {
            ev.preventDefault();
            doSave();
        }
        if (ev.key === 'Escape') {
            ev.preventDefault();
            cancel();
        }
    });

    wrap.appendChild(iconEl);
    wrap.appendChild(input);
    wrap.appendChild(saveBtn);
    wrap.appendChild(cancelBtn);
    li.appendChild(wrap);

    requestAnimationFrame(() => {
        input.focus();
        input.select();
    });
}

async function deleteEntry(name, type) {
    const dir = normalizePath(document.getElementById('path-input').value);
    const full = joinPath(dir, name);
    const kind = type === 'd' ? 'folder' : 'item';
    if (!confirm('Delete ' + kind + ' "' + name + '"? This cannot be undone.')) return;
    clearFlash();
    try {
        const res = await fetch(@json(route('servers.files.delete', $server)), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': CSRF,
            },
            body: JSON.stringify({ path: full }),
        });
        const data = await res.json();
        if (data.ok) {
            showOk('Deleted.');
            if (currentFile === full) {
                currentFile = null;
                document.getElementById('save-btn').disabled = true;
                document.getElementById('download-btn').disabled = true;
                document.getElementById('editor').disabled = true;
                document.getElementById('editor').value = '';
                document.getElementById('editor-hint').textContent = 'Select a file to edit.';
            }
            loadList(true);
        } else {
            showErr(data.message || 'Delete failed');
        }
    } catch {
        showErr('Delete failed');
    }
}

async function openFile(fullPath) {
    clearFlash();
    fullPath = normalizePath(fullPath);
    currentFile = fullPath;
    document.getElementById('editor-hint').textContent = fullPath;
    document.getElementById('editor').value = 'Loading…';
    document.getElementById('editor').disabled = true;
    document.getElementById('save-btn').disabled = true;
    document.getElementById('download-btn').disabled = true;
    try {
        const url = new URL(@json(route('servers.files.read', $server)));
        url.searchParams.set('path', fullPath);
        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
        const data = await res.json();
        if (!data.ok) {
            document.getElementById('editor').value = '';
            document.getElementById('download-btn').disabled = true;
            showErr(data.message || 'Could not read file');
            return;
        }
        if (data.binary) {
            document.getElementById('editor').value = '[Binary file — use Download or Terminal.]';
            document.getElementById('editor').disabled = true;
            document.getElementById('save-btn').disabled = true;
            document.getElementById('download-btn').disabled = false;
            return;
        }
        document.getElementById('editor').value = data.content ?? '';
        document.getElementById('editor').disabled = false;
        document.getElementById('save-btn').disabled = false;
        document.getElementById('download-btn').disabled = false;
    } catch {
        document.getElementById('editor').value = '';
        document.getElementById('download-btn').disabled = true;
        showErr('Request failed');
    }
}

function downloadCurrentFile() {
    if (!currentFile) return;
    const url = new URL(@json(route('servers.files.download', $server)));
    url.searchParams.set('path', currentFile);
    window.location.assign(url.toString());
}

function toggleNewFolderBar(show) {
    const bar = document.getElementById('new-folder-bar');
    const inp = document.getElementById('new-folder-input');
    if (!bar || !inp) return;
    if (show) {
        bar.classList.remove('hidden');
        inp.value = '';
        requestAnimationFrame(() => { inp.focus(); });
    } else {
        bar.classList.add('hidden');
        inp.value = '';
    }
}

async function submitNewFolder() {
    const inp = document.getElementById('new-folder-input');
    const name = (inp?.value || '').trim().replace(/\u0000/g, '');
    if (!name || name.includes('/') || name === '.' || name === '..') {
        showErr('Enter a single folder name (no slashes).');
        return;
    }
    clearFlash();
    const parent = normalizePath(document.getElementById('path-input').value);
    try {
        const res = await fetch(@json(route('servers.files.mkdir', $server)), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': CSRF,
            },
            body: JSON.stringify({ parent, name }),
        });
        const data = await res.json().catch(() => ({}));
        if (data.ok) {
            showOk('Folder created.');
            toggleNewFolderBar(false);
            loadList(true);
        } else {
            showErr(data.message || 'Could not create folder');
        }
    } catch {
        showErr('Could not create folder');
    }
}

const newFolderInput = document.getElementById('new-folder-input');
if (newFolderInput) {
    newFolderInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            submitNewFolder();
        }
        if (e.key === 'Escape') {
            e.preventDefault();
            toggleNewFolderBar(false);
        }
    });
}

document.getElementById('upload-input').addEventListener('change', async function () {
    const input = this;
    const file = input.files && input.files[0];
    input.value = '';
    if (!file) return;
    clearFlash();
    const dir = normalizePath(document.getElementById('path-input').value);
    const fd = new FormData();
    fd.append('directory', dir);
    fd.append('file', file);
    fd.append('_token', CSRF);
    try {
        const res = await fetch(@json(route('servers.files.upload', $server)), {
            method: 'POST',
            body: fd,
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await res.json().catch(() => ({}));
        if (data.ok) {
            showOk('Uploaded: ' + (data.path || file.name));
            loadList(true);
        } else {
            showErr(data.message || 'Upload failed');
        }
    } catch {
        showErr('Upload failed');
    }
});

async function saveFile() {
    if (!currentFile) return;
    clearFlash();
    const content = document.getElementById('editor').value;
    try {
        const res = await fetch(@json(route('servers.files.write', $server)), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': CSRF,
            },
            body: JSON.stringify({ path: currentFile, content }),
        });
        const data = await res.json();
        if (data.ok) {
            showOk('Saved.');
        } else {
            showErr(data.message || 'Save failed');
        }
    } catch {
        showErr('Request failed');
    }
}

document.getElementById('path-input').addEventListener('keydown', (e) => {
    if (e.key === 'Enter') { e.preventDefault(); loadList(); }
});

document.getElementById('open-hint').textContent = '(' + OPEN_HINT + ')';
loadList();
</script>
@endsection
