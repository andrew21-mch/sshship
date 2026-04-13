@extends('layouts.app')

@section('title', 'Import app – '.$server->name)
@section('description', 'Discover and import an application that already exists on your VPS.')

@section('breadcrumb')
    <a href="{{ route('servers.index') }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Servers</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <a href="{{ route('servers.show', $server) }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">{{ $server->name }}</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-400">Import</span>
@endsection

@section('content')
<div class="w-full max-w-none space-y-6">
    <div class="flex items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Import app from server</h1>
            <p class="mt-1 text-sm text-slate-400">
                Scan <span class="text-slate-200">{{ $server->name }}</span> for likely app directories (git, composer, node, docker).
            </p>
        </div>
        <a href="{{ route('servers.show', $server) }}" class="rounded-lg border border-slate-800 px-3 py-2 text-xs font-semibold text-slate-200 hover:bg-slate-900/60">Back</a>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-4">
        <div class="flex items-center justify-between">
            <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Discovery</h2>
            <button type="button" id="scan-btn" class="rounded-lg bg-indigo-500 px-3 py-2 text-xs font-semibold text-slate-950 hover:bg-indigo-400">
                Scan now
            </button>
        </div>
        <p class="text-[11px] text-slate-500">Best-effort scan (up to 3 directory levels) under common roots like <code class="text-slate-400">/var/www</code>, <code class="text-slate-400">/webapps</code>, <code class="text-slate-400">/opt/deploys</code>.</p>

        <div id="scan-state" class="text-xs text-slate-400 hidden"></div>

        <div class="overflow-hidden rounded-lg border border-slate-800">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-950/40 text-[11px] uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-3 py-2">Path</th>
                        <th class="px-3 py-2">Markers</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody id="apps-body" class="divide-y divide-slate-800 bg-slate-900/20">
                    <tr>
                        <td class="px-3 py-3 text-xs text-slate-500" colspan="3">Click “Scan now” to discover apps.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <form method="POST" action="{{ route('servers.import.store', $server) }}" class="pt-4 space-y-3">
            @csrf
            <h3 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Import selected path</h3>
            <div class="grid md:grid-cols-3 gap-3">
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-slate-300 mb-1" for="path">Absolute path</label>
                    <input id="path" name="path" type="text" value="{{ old('path') }}" placeholder="/var/www/my-app"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    @error('path')<p class="mt-1 text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-300 mb-1" for="name">Project name (optional)</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" placeholder="my-app"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    @error('name')<p class="mt-1 text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
            </div>
            <p class="text-[11px] text-slate-500">This creates a project stub. Next you’ll choose Git/Upload/Docker and configure build commands.</p>
            <div class="flex justify-end">
                <button type="submit" class="rounded-lg bg-emerald-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-emerald-400">Import project</button>
            </div>
        </form>
    </div>
</div>

<script>
(() => {
  const scanBtn = document.getElementById('scan-btn');
  const state = document.getElementById('scan-state');
  const body = document.getElementById('apps-body');
  const pathInput = document.getElementById('path');

  const endpoint = @json(route('servers.discover-apps', $server));

  function setState(msg, cls) {
    state.className = 'text-xs ' + (cls || 'text-slate-400');
    state.textContent = msg;
    state.classList.remove('hidden');
  }

  function render(apps) {
    body.innerHTML = '';
    if (!apps || apps.length === 0) {
      body.innerHTML = '<tr><td class="px-3 py-3 text-xs text-slate-500" colspan="3">No apps found. You can still import by typing a path below.</td></tr>';
      return;
    }
    for (const a of apps) {
      const markers = (a.markers || []).map(m => `<span class="inline-flex items-center rounded-full border border-slate-700 bg-slate-950/50 px-2 py-0.5 text-[10px] text-slate-300 mr-1">${m}</span>`).join('');
      const tr = document.createElement('tr');
      tr.innerHTML = `
        <td class="px-3 py-2 text-xs text-slate-200 font-mono">${a.path}</td>
        <td class="px-3 py-2">${markers || '<span class="text-xs text-slate-600">—</span>'}</td>
        <td class="px-3 py-2 text-right">
          <button type="button" class="pick rounded-lg border border-slate-700 px-2 py-1 text-[11px] text-slate-200 hover:bg-slate-800" data-path="${a.path}">Use</button>
        </td>
      `;
      body.appendChild(tr);
    }

    body.querySelectorAll('button.pick').forEach(btn => {
      btn.addEventListener('click', () => {
        pathInput.value = btn.getAttribute('data-path') || '';
        pathInput.focus();
      });
    });
  }

  async function scan() {
    setState('Scanning…', 'text-slate-400');
    scanBtn.disabled = true;
    try {
      const res = await fetch(endpoint, { headers: { 'Accept': 'application/json' } });
      const json = await res.json();
      if (!json.ok) {
        setState(json.message || 'Scan failed.', 'text-red-400');
        render([]);
        return;
      }
      setState(`Found ${json.apps?.length || 0} app(s).`, 'text-emerald-400');
      render(json.apps || []);
    } catch (e) {
      setState('Scan failed (network error).', 'text-red-400');
      render([]);
    } finally {
      scanBtn.disabled = false;
    }
  }

  scanBtn.addEventListener('click', scan);
})();
</script>
@endsection

