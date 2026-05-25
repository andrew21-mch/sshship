@extends('layouts.app')

@section('title', 'New database migration')
@section('description', 'Migrate a database between servers.')

@section('content')
<div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8 py-10">
    <div class="mb-6">
        <a href="{{ route('db-migrations.index') }}" class="text-sm text-slate-400 hover:text-slate-200">← Back</a>
        <h1 class="mt-2 text-2xl font-bold text-slate-50">New database migration</h1>
        <p class="mt-2 text-sm text-slate-400">Pick a source server, choose a database, then pick a target server.</p>
    </div>

    <form method="POST" action="{{ route('db-migrations.store') }}" class="space-y-6">
        @csrf

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="source_server_id">Source server</label>
                <select id="source_server_id" name="source_server_id"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    <option value="">Select…</option>
                    @foreach($servers as $s)
                        <option value="{{ $s->id }}" data-server-public-id="{{ $s->public_id }}" @selected(old('source_server_id') == $s->id)>{{ $s->name }} ({{ $s->host }})</option>
                    @endforeach
                </select>
                @error('source_server_id')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="target_server_id">Target server</label>
                <select id="target_server_id" name="target_server_id"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    <option value="">Select…</option>
                    @foreach($servers as $s)
                        <option value="{{ $s->id }}" @selected(old('target_server_id') == $s->id)>{{ $s->name }} ({{ $s->host }})</option>
                    @endforeach
                </select>
                @error('target_server_id')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="db_engine">Engine</label>
                <select id="db_engine" name="db_engine"
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    <option value="mysql" @selected(old('db_engine','mysql')==='mysql')>MySQL / MariaDB</option>
                    <option value="postgres" @selected(old('db_engine')==='postgres')>Postgres</option>
                    <option value="mongo" @selected(old('db_engine')==='mongo')>MongoDB</option>
                </select>
                @error('db_engine')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>

            <div class="sm:col-span-2 space-y-1.5">
                <div class="flex items-center justify-between">
                    <label class="block text-xs font-medium text-slate-300" for="db_name">Database</label>
                    <button type="button" id="load-dbs"
                            class="text-xs text-indigo-400 hover:text-indigo-300">
                        Load from source server
                    </button>
                </div>
                <input id="db_name" name="db_name" type="text" value="{{ old('db_name') }}"
                       placeholder="Type database name (or load list)"
                       list="db_name_list"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-700 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                <datalist id="db_name_list"></datalist>
                <p id="db-help" class="text-xs text-slate-500">Click “Load from source server” to populate suggestions.</p>
                @error('db_name')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="rounded-2xl border border-slate-800 bg-slate-950/40 p-4 space-y-3">
            <div class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Connection</div>
            <p class="text-xs text-slate-500">
                MySQL/Postgres requires: database name, host, user. Mongo requires a URI.
            </p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="db_host">DB host</label>
                    <input id="db_host" name="db_host" type="text" value="{{ old('db_host','127.0.0.1') }}"
                           class="w-full rounded-lg border border-slate-800 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    @error('db_host')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="db_port">DB port</label>
                    <input id="db_port" name="db_port" type="number" value="{{ old('db_port') }}"
                           placeholder="3306 (mysql) / 5432 (postgres)"
                           class="w-full rounded-lg border border-slate-800 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-700 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    @error('db_port')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="db_user">DB user</label>
                    <input id="db_user" name="db_user" type="text" value="{{ old('db_user','root') }}"
                           class="w-full rounded-lg border border-slate-800 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    @error('db_user')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="db_password">DB password</label>
                    <input id="db_password" name="db_password" type="password" value="{{ old('db_password') }}"
                           class="w-full rounded-lg border border-slate-800 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                </div>
            </div>

            <div id="mongo-row" class="space-y-1.5 hidden">
                <label class="block text-xs font-medium text-slate-300" for="mongo_uri">Mongo URI</label>
                <input id="mongo_uri" name="mongo_uri" type="text" value="{{ old('mongo_uri') }}"
                       placeholder="mongodb://user:pass@127.0.0.1:27017/dbname"
                       class="w-full rounded-lg border border-slate-800 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-700 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                @error('mongo_uri')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <button type="submit"
                    class="rounded-xl bg-emerald-500 px-5 py-2.5 text-sm font-semibold text-emerald-950 hover:bg-emerald-400">
                Queue migration
            </button>
        </div>
    </form>
</div>

<script>
    (function () {
        const src = document.getElementById('source_server_id');
        const engine = document.getElementById('db_engine');
        const loadBtn = document.getElementById('load-dbs');
        const nameInput = document.getElementById('db_name');
        const list = document.getElementById('db_name_list');
        const mongoRow = document.getElementById('mongo-row');
        const host = document.getElementById('db_host');
        const port = document.getElementById('db_port');
        const user = document.getElementById('db_user');
        const pass = document.getElementById('db_password');

        function updateEngineUI() {
            const e = (engine.value || 'mysql');
            mongoRow.classList.toggle('hidden', e !== 'mongo');
            const isMongo = e === 'mongo';

            if (nameInput) nameInput.disabled = isMongo;
            if (host) host.disabled = isMongo;
            if (user) user.disabled = isMongo;
            if (pass) pass.disabled = isMongo;

            if (port && !port.value) {
                if (e === 'postgres') port.value = '5432';
                if (e === 'mysql') port.value = '3306';
            }
            if (user && !user.value) {
                if (e === 'postgres') user.value = 'postgres';
                if (e === 'mysql') user.value = 'root';
            }
        }
        updateEngineUI();
        engine.addEventListener('change', updateEngineUI);

        async function load() {
            const serverId = src.value;
            const serverPublicId = src.selectedOptions[0]?.dataset.serverPublicId || '';
            const e = engine.value;
            if (!serverId || !serverPublicId) return;

            loadBtn.textContent = 'Loading...';
            loadBtn.disabled = true;
            if (list) list.innerHTML = '';

            try {
                const res = await fetch(`/servers/${encodeURIComponent(serverPublicId)}/databases.json?engine=${encodeURIComponent(e)}`, {
                    headers: { 'Accept': 'application/json' }
                });
                const data = await res.json();
                if (!data.ok) throw new Error(data.message || 'Failed');

                const dbs = Array.isArray(data.databases) ? data.databases : [];
                if (list) {
                    for (const name of dbs) {
                        const opt = document.createElement('option');
                        opt.value = name;
                        list.appendChild(opt);
                    }
                }
                if (nameInput && !nameInput.value && dbs.length === 1) {
                    nameInput.value = dbs[0];
                }
                loadBtn.textContent = 'Reload';
            } catch (err) {
                loadBtn.textContent = 'Retry';
            } finally {
                loadBtn.disabled = false;
            }
        }

        loadBtn.addEventListener('click', load);
    })();
</script>
@endsection

