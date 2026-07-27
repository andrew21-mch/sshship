@extends('layouts.app')
@section('title', 'New GitHub Runner')

@section('breadcrumb')
    <a href="{{ route('runners.index') }}" class="text-sm text-slate-500 hover:text-slate-300">GitHub Runners</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <span class="text-sm text-slate-400">New runner</span>
@endsection

@section('content')
<div class="w-full max-w-2xl space-y-6">

    <div>
        <h1 class="text-xl font-semibold text-slate-50">Install a GitHub Actions runner</h1>
        <p class="mt-1 text-sm text-slate-400">sshship will download the official Actions runner onto your server, register it with GitHub, and keep it running under systemd.</p>
    </div>

    @if ($errors->any())
        <div class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300 space-y-1">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    @if ($servers->isEmpty())
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-8 text-center">
            <p class="text-slate-400 font-medium">No servers registered yet</p>
            <p class="text-xs text-slate-600 mt-1">Add a server first, then install a runner on it.</p>
            <a href="{{ route('servers.create') }}" class="mt-4 btn-primary">Add a server</a>
        </div>
    @else
        <form method="POST" action="{{ route('runners.store') }}" class="space-y-5 rounded-xl border border-slate-800 bg-slate-900/60 p-6">
            @csrf

            <div class="space-y-1.5">
                <label class="text-xs font-medium text-slate-300">Name</label>
                <input name="name" type="text" required value="{{ old('name') }}"
                       placeholder="CI runner"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
            </div>

            <div class="space-y-1.5">
                <label class="text-xs font-medium text-slate-300">Server</label>
                <select name="server_id" required
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                    <option value="">— pick a server —</option>
                    @foreach ($servers as $server)
                        <option value="{{ $server->id }}" {{ (string) old('server_id', $preselectServerId) === (string) $server->id ? 'selected' : '' }}>
                            {{ $server->name }} ({{ $server->host }})
                        </option>
                    @endforeach
                </select>
                <p class="text-[11px] text-slate-600">Prefer a dedicated CI VPS — workflow jobs get shell access on this machine.</p>
            </div>

            <div class="grid sm:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Scope</label>
                    <select name="scope" id="runner-scope" required
                            class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                        <option value="repo" {{ old('scope', 'repo') === 'repo' ? 'selected' : '' }}>Repository</option>
                        <option value="org" {{ old('scope') === 'org' ? 'selected' : '' }}>Organization</option>
                    </select>
                </div>
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Install path</label>
                    <input name="install_path" type="text" required value="{{ old('install_path', '/opt/actions-runner') }}"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 outline-none focus:border-emerald-500 transition">
                </div>
            </div>

            <div class="space-y-1.5">
                <label class="text-xs font-medium text-slate-300">GitHub URL</label>
                <input name="github_url" type="text" required value="{{ old('github_url') }}"
                       placeholder="https://github.com/owner/repo"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 transition">
                <p class="text-[11px] text-slate-600" id="github-url-hint">Repo scope: <code class="text-slate-400">https://github.com/owner/repo</code>. Org scope: <code class="text-slate-400">https://github.com/my-org</code>.</p>
            </div>

            <div class="space-y-1.5">
                <label class="text-xs font-medium text-slate-300">Runner name <span class="text-slate-600">(optional)</span></label>
                <input name="runner_name" type="text" value="{{ old('runner_name') }}"
                       placeholder="Defaults to sshship-&lt;server-id&gt;"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 transition">
            </div>

            <div class="space-y-1.5">
                <label class="text-xs font-medium text-slate-300">Extra labels <span class="text-slate-600">(optional, comma-separated)</span></label>
                <input name="labels" type="text" value="{{ old('labels') }}"
                       placeholder="ci, backup"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 transition">
                <p class="text-[11px] text-slate-600">Always includes <code class="text-slate-400">self-hosted</code>, <code class="text-slate-400">linux</code>, <code class="text-slate-400">sshship</code>, and <code class="text-slate-400">server-…</code>.</p>
            </div>

            <div class="space-y-1.5">
                <label class="text-xs font-medium text-slate-300">GitHub personal access token</label>
                <input name="github_pat" type="password" required value="{{ old('github_pat') }}"
                       autocomplete="off"
                       placeholder="ghp_… or fine-grained PAT"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 transition">
                <p class="text-[11px] text-slate-600">Stored encrypted. Repo runners need <code class="text-slate-400">repo</code> (classic) or admin access to Actions. Org runners need <code class="text-slate-400">admin:org</code>. Used only to mint short-lived registration/remove tokens.</p>
            </div>

            <div class="rounded-lg border border-amber-500/20 bg-amber-500/5 p-4 space-y-2 text-xs text-amber-200/80">
                <p class="font-semibold text-amber-200">Security</p>
                <ul class="space-y-1 list-disc list-inside text-amber-200/70">
                    <li>Jobs on this runner can run arbitrary code as the install user (typically root via svc.sh).</li>
                    <li>Do not install on a production app server unless you trust every workflow that can target these labels.</li>
                    <li>sshship cannot auto-detect when GitHub free minutes are exhausted — flip <code class="text-amber-100">runs-on</code> in your workflow (snippets after install).</li>
                </ul>
            </div>

            <div class="flex items-center gap-3 pt-1">
                <button type="submit"
                        class="rounded-lg bg-sky-500 px-5 py-2 text-sm font-semibold text-slate-950 hover:bg-sky-400 transition-colors">
                    Install &amp; register runner
                </button>
                <a href="{{ route('runners.index') }}" class="text-sm text-slate-400 hover:text-slate-200">Cancel</a>
            </div>
        </form>
    @endif

</div>
@endsection
