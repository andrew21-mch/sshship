@extends('layouts.app')

@section('title', 'New migration')
@section('description', 'Migrate an application from one VPS to another without deleting the source.')

@section('content')
<div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8 py-10">
    <div class="mb-6">
        <a href="{{ route('projects.show', $project) }}" class="text-sm text-slate-400 hover:text-slate-200">← Back to project</a>
        <h1 class="mt-2 text-2xl font-bold text-slate-50">Migration</h1>
        <p class="mt-2 text-sm text-slate-400">
            This will <span class="text-slate-200 font-medium">copy</span> data to the target server. It will <span class="text-slate-200 font-medium">not delete</span> anything on the source.
        </p>
    </div>

    @if (session('plan_error'))
        <div class="mb-6 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-200">
            {{ session('plan_error') }}
        </div>
    @endif

    <form method="POST" action="{{ route('migrations.store', $project) }}" class="space-y-6">
        @csrf

        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
            <h2 class="text-sm font-semibold text-slate-100">Servers</h2>
            <div class="mt-4 grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">Source</label>
                    <div class="rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2 text-sm text-slate-200">
                        {{ $sourceServer?->name ?? '—' }}
                        <span class="text-slate-500">({{ $sourceServer?->host }})</span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500">Current server attached to this project.</p>
                </div>

                <div>
                    <label for="target_server_id" class="block text-xs font-medium text-slate-400 mb-1">Target</label>
                    <select id="target_server_id" name="target_server_id" class="w-full rounded-lg border border-slate-700 bg-slate-950/40 px-3 py-2 text-sm text-slate-200">
                        @foreach ($servers as $s)
                            <option value="{{ $s->id }}">{{ $s->name }} ({{ $s->host }})</option>
                        @endforeach
                    </select>
                    @error('target_server_id')<p class="mt-1 text-xs text-red-300">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-semibold text-slate-100">Files</h2>
                <div class="flex items-center gap-3">
                    <button type="button" id="discover-paths-btn" class="text-[11px] text-indigo-400 hover:text-indigo-300 transition-colors">
                        Load paths from source server
                    </button>
                <label class="flex items-center gap-2 text-xs text-slate-300">
                    <input type="checkbox" name="migrate_files" value="1" checked class="rounded border-slate-600 bg-slate-950/40 text-emerald-500">
                    Copy files
                </label>
                </div>
            </div>
            <p class="mt-2 text-xs text-slate-500">One absolute path per line. Example: <code class="text-slate-300">/var/www/my-app</code> or <code class="text-slate-300">/var/www/my-app/storage</code>.</p>
            <textarea id="files_paths" name="files_paths" rows="4" class="mt-3 w-full rounded-lg border border-slate-700 bg-slate-950/40 px-3 py-2 font-mono text-xs text-slate-200"
                      placeholder="/var/www/my-app">{{ old('files_paths') }}</textarea>
            @error('files_paths')<p class="mt-1 text-xs text-red-300">{{ $message }}</p>@enderror
            <div id="discover-paths-state" class="mt-2 text-[11px] text-slate-500 hidden"></div>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-semibold text-slate-100">Domains & NGINX (auto-discover)</h2>
                <button type="button" id="discover-nginx-btn" class="text-[11px] text-indigo-400 hover:text-indigo-300 transition-colors">
                    Load domains from source NGINX
                </button>
            </div>
            <p class="mt-2 text-xs text-slate-500">
                This scans the source server for enabled NGINX sites and extracts <span class="font-mono">server_name</span> and <span class="font-mono">root</span>.
            </p>
            <div id="nginx-sites" class="mt-3 space-y-2 text-xs text-slate-200"></div>
            <div id="discover-nginx-state" class="mt-2 text-[11px] text-slate-500 hidden"></div>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
            <h2 class="text-sm font-semibold text-slate-100">Database (optional)</h2>
            <p class="mt-2 text-xs text-slate-500">For MVP: restores into an existing database on the target. Source is never deleted.</p>

            <div class="mt-4 grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">Engine</label>
                    <select name="db_engine" class="w-full rounded-lg border border-slate-700 bg-slate-950/40 px-3 py-2 text-sm text-slate-200">
                        <option value="">No database</option>
                        <option value="postgres" @selected(old('db_engine')==='postgres')>Postgres</option>
                        <option value="mysql" @selected(old('db_engine')==='mysql')>MySQL/MariaDB</option>
                        <option value="mongo" @selected(old('db_engine')==='mongo')>MongoDB</option>
                    </select>
                    @error('db_engine')<p class="mt-1 text-xs text-red-300">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">Database name (pg/mysql)</label>
                    <input name="db_name" value="{{ old('db_name') }}" class="w-full rounded-lg border border-slate-700 bg-slate-950/40 px-3 py-2 text-sm text-slate-200" placeholder="app_db">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">Host</label>
                    <input name="db_host" value="{{ old('db_host','127.0.0.1') }}" class="w-full rounded-lg border border-slate-700 bg-slate-950/40 px-3 py-2 text-sm text-slate-200" placeholder="127.0.0.1">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">Port</label>
                    <input name="db_port" value="{{ old('db_port') }}" class="w-full rounded-lg border border-slate-700 bg-slate-950/40 px-3 py-2 text-sm text-slate-200" placeholder="5432 / 3306 / 27017">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">User (pg/mysql)</label>
                    <input name="db_user" value="{{ old('db_user') }}" class="w-full rounded-lg border border-slate-700 bg-slate-950/40 px-3 py-2 text-sm text-slate-200" placeholder="app_user">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">Password (pg/mysql)</label>
                    <input name="db_password" value="{{ old('db_password') }}" class="w-full rounded-lg border border-slate-700 bg-slate-950/40 px-3 py-2 text-sm text-slate-200" placeholder="••••••••">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-slate-400 mb-1">Mongo URI (mongo)</label>
                    <input name="mongo_uri" value="{{ old('mongo_uri') }}" class="w-full rounded-lg border border-slate-700 bg-slate-950/40 px-3 py-2 text-sm text-slate-200" placeholder="mongodb://user:pass@127.0.0.1:27017/db">
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('projects.show', $project) }}" class="rounded-lg border border-slate-700 px-4 py-2 text-sm font-semibold text-slate-200 hover:bg-slate-800">Cancel</a>
            <button type="submit" class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400">
                Queue migration
            </button>
        </div>
    </form>
</div>

<script>
(() => {
  const btn = document.getElementById('discover-paths-btn');
  const state = document.getElementById('discover-paths-state');
  const ta = document.getElementById('files_paths');
  if (!btn || !state || !ta) return;

  const endpoint = @json(route('migrations.discover-paths', $project));
  const nginxEndpoint = @json($sourceServer ? route('servers.nginx-sites', $sourceServer) : null);
  const nginxBtn = document.getElementById('discover-nginx-btn');
  const nginxState = document.getElementById('discover-nginx-state');
  const nginxBox = document.getElementById('nginx-sites');

  function setState(msg, ok) {
    state.textContent = msg;
    state.className = 'mt-2 text-[11px] ' + (ok ? 'text-emerald-400' : 'text-slate-500');
    state.classList.remove('hidden');
  }

  function setNginxState(msg, ok) {
    if (!nginxState) return;
    nginxState.textContent = msg;
    nginxState.className = 'mt-2 text-[11px] ' + (ok ? 'text-emerald-400' : 'text-slate-500');
    nginxState.classList.remove('hidden');
  }

  btn.addEventListener('click', async () => {
    btn.disabled = true;
    setState('Scanning source server…', false);
    try {
      const res = await fetch(endpoint, { headers: { 'Accept': 'application/json' }});
      const json = await res.json();
      if (!json.ok) {
        setState(json.message || 'Scan failed.', false);
        return;
      }
      const paths = (json.paths || []).filter(Boolean);
      if (paths.length === 0) {
        setState('No paths found. You can still paste paths manually.', false);
        return;
      }
      // Merge into textarea, preserving user edits.
      const existing = (ta.value || '').split(/\r?\n/).map(s => s.trim()).filter(Boolean);
      const merged = Array.from(new Set([...existing, ...paths]));
      ta.value = merged.join('\n') + '\n';
      setState(`Loaded ${paths.length} path(s) from source.`, true);
    } catch (e) {
      setState('Scan failed (network error).', false);
    } finally {
      btn.disabled = false;
    }
  });

  if (nginxBtn && nginxEndpoint && nginxState && nginxBox) {
    nginxBtn.addEventListener('click', async () => {
      nginxBtn.disabled = true;
      setNginxState('Scanning NGINX sites…', false);
      nginxBox.innerHTML = '';
      try {
        const res = await fetch(nginxEndpoint, { headers: { 'Accept': 'application/json' }});
        const json = await res.json();
        if (!json.ok) {
          setNginxState(json.message || 'Scan failed.', false);
          return;
        }
        const sites = (json.sites || []);
        if (!sites.length) {
          setNginxState('No enabled NGINX sites found.', false);
          return;
        }
        for (const s of sites) {
          const file = (s.file || '');
          const sns = (s.server_names || []).filter(Boolean).join(', ');
          const roots = (s.roots || []).filter(Boolean).join(', ');
          const row = document.createElement('div');
          row.className = 'rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2';
          row.innerHTML = `
            <div class="text-[11px] text-slate-500 font-mono break-all">${file}</div>
            <div class="mt-1"><span class="text-slate-500">server_name:</span> <span class="font-mono break-all">${sns || '—'}</span></div>
            <div class="mt-0.5"><span class="text-slate-500">root:</span> <span class="font-mono break-all">${roots || '—'}</span></div>
          `;
          nginxBox.appendChild(row);
        }
        setNginxState(`Loaded ${sites.length} NGINX file(s).`, true);
      } catch (e) {
        setNginxState('Scan failed (network error).', false);
      } finally {
        nginxBtn.disabled = false;
      }
    });
  }
})();
</script>
@endsection

