@extends('layouts.app')
@section('title', 'Environments — '.$project->name)

@section('breadcrumb')
    <a href="{{ route('projects.index') }}" class="text-sm text-slate-500 hover:text-slate-300">Projects</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <a href="{{ route('projects.show', $project) }}" class="text-sm text-slate-500 hover:text-slate-300">{{ $project->name }}</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <span class="text-sm text-slate-400">Environments</span>
@endsection

@section('content')
<div class="w-full space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Environments</h1>
            <p class="mt-1 text-sm text-slate-400">Deploy the same project to different servers with different branches and configs.</p>
        </div>
        <button onclick="document.getElementById('new-env-form').classList.toggle('hidden')"
                class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
            Add environment
        </button>
    </div>

    @if (session('status'))
        <div class="flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            <svg class="h-4 w-4 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd"/></svg>
            {{ session('status') }}
        </div>
    @endif

    {{-- Add environment form --}}
    <div id="new-env-form" class="hidden rounded-xl border border-slate-800 bg-slate-900/60 p-6">
        <h2 class="text-sm font-semibold text-slate-200 mb-4">New environment</h2>
        <form method="POST" action="{{ route('environments.store', $project) }}" class="space-y-4">
            @csrf
            <div class="grid md:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Name <span class="text-slate-600">(lowercase, e.g. staging, production)</span></label>
                    <input name="name" type="text" required placeholder="staging"
                           pattern="[a-z0-9_-]+"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    @error('name')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Branch override <span class="text-slate-600">(blank = use project default)</span></label>
                    <input name="branch" type="text" placeholder="{{ $project->branch ?? 'main' }}"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                </div>
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Server override <span class="text-slate-600">(blank = use project server)</span></label>
                    <select name="server_id"
                            class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition appearance-none">
                        <option value="">— same as project —</option>
                        @foreach ($servers as $server)
                            <option value="{{ $server->id }}">{{ $server->name }} ({{ $server->host }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Deploy path override <span class="text-slate-600">(blank = use project path)</span></label>
                    <input name="deploy_path" type="text" placeholder="{{ $project->deploy_path }}"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                </div>
            </div>
            <label class="flex items-center gap-2.5 cursor-pointer">
                <input type="checkbox" name="is_default" value="1"
                       class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500">
                <span class="text-sm text-slate-300">Set as default environment</span>
            </label>
            <div class="flex gap-3 pt-1">
                <button type="submit" class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">Save</button>
                <button type="button" onclick="document.getElementById('new-env-form').classList.add('hidden')"
                        class="text-sm text-slate-400 hover:text-slate-200">Cancel</button>
            </div>
        </form>
    </div>

    {{-- Environments list --}}
    @forelse ($environments as $env)
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-3.5 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold
                    {{ $env->name === 'production' ? 'border-red-500/40 bg-red-500/10 text-red-300' :
                       ($env->name === 'staging'   ? 'border-amber-500/40 bg-amber-500/10 text-amber-300' :
                                                     'border-slate-600 bg-slate-800 text-slate-300') }}">
                    {{ $env->name }}
                </span>
                @if ($env->is_default)
                    <span class="text-[10px] text-slate-500 border border-slate-700 rounded px-1.5 py-0.5">default</span>
                @endif
            </div>
            <div class="flex items-center gap-2">
                <button type="button" onclick="deployEnv({{ $env->id }})"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-3.5 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 0 1 0 1.972l-11.54 6.347c-.75.412-1.667-.13-1.667-.986V5.653Z"/></svg>
                    Deploy
                </button>
                <button onclick="document.getElementById('edit-env-{{ $env->id }}').classList.toggle('hidden')"
                        class="rounded border border-slate-700 bg-slate-800 p-1.5 text-slate-400 hover:text-slate-200 hover:bg-slate-700 transition-colors">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/></svg>
                </button>
                <form method="POST" action="{{ route('environments.destroy', [$project, $env]) }}"
                      onsubmit="return confirm('Delete this environment?')" class="inline">
                    @csrf @method('DELETE')
                    <button type="submit" class="rounded border border-slate-700 bg-slate-800 p-1.5 text-slate-400 hover:text-red-400 hover:border-red-500/40 transition-colors">
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>
                    </button>
                </form>
            </div>
        </div>

        {{-- Config summary --}}
        <div class="px-5 py-4 grid sm:grid-cols-3 gap-3 text-xs">
            <div>
                <p class="text-slate-500 mb-0.5">Branch</p>
                <code class="text-slate-300">{{ $env->branch ?: '← '.$project->branch }}</code>
            </div>
            <div>
                <p class="text-slate-500 mb-0.5">Server</p>
                <span class="text-slate-300">{{ $env->server?->name ?: '← '.$project->server?->name }}</span>
            </div>
            <div>
                <p class="text-slate-500 mb-0.5">Deploy path</p>
                <code class="text-slate-300 text-[10px]">{{ $env->deploy_path ?: '← '.$project->deploy_path }}</code>
            </div>
        </div>

        {{-- Inline edit --}}
        <div id="edit-env-{{ $env->id }}" class="hidden border-t border-slate-800 px-5 py-4">
            <form method="POST" action="{{ route('environments.update', [$project, $env]) }}" class="space-y-3">
                @csrf @method('PUT')
                <div class="grid md:grid-cols-3 gap-3">
                    <input name="branch" value="{{ $env->branch }}" placeholder="branch" type="text"
                           class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    <select name="server_id"
                            class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                        <option value="">— same as project —</option>
                        @foreach ($servers as $server)
                            <option value="{{ $server->id }}" @selected($env->server_id == $server->id)>{{ $server->name }}</option>
                        @endforeach
                    </select>
                    <input name="deploy_path" value="{{ $env->deploy_path }}" placeholder="deploy path" type="text"
                           class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm font-mono text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                </div>
                <div class="flex items-center gap-4">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="is_default" value="1" @checked($env->is_default)
                               class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500">
                        <span class="text-xs text-slate-300">Default environment</span>
                    </label>
                    <button type="submit" class="rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400">Save</button>
                    <button type="button" onclick="document.getElementById('edit-env-{{ $env->id }}').classList.add('hidden')"
                            class="text-xs text-slate-400 hover:text-slate-200">Cancel</button>
                </div>
            </form>
        </div>
    </div>
    @empty
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 py-16 text-center">
            <svg class="mx-auto h-10 w-10 text-slate-700 mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 6.878V6a2.25 2.25 0 0 1 2.25-2.25h7.5A2.25 2.25 0 0 1 18 6v.878m-12 0c.235-.083.487-.128.75-.128h10.5c.263 0 .515.045.75.128m-12 0A2.25 2.25 0 0 0 4.5 9v.878m13.5-3A2.25 2.25 0 0 1 19.5 9v.878m0 0c.235-.083.487-.128.75-.128h.375a2.25 2.25 0 0 1 0 4.5H.375a2.25 2.25 0 0 1 0-4.5H.75c.263 0 .515.045.75.128"/>
            </svg>
            <p class="text-sm text-slate-400">No environments yet.</p>
            <p class="text-xs text-slate-600 mt-1">Add a staging or production environment to deploy independently.</p>
        </div>
    @endforelse

</div>

<script>
const CSRF = document.querySelector('meta[name=csrf-token]')?.content ?? '{{ csrf_token() }}';

async function deployEnv(envId) {
    const url = '{{ route('environments.deploy', [$project, '__ID__']) }}'.replace('__ID__', envId);
    try {
        const res  = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' } });
        const data = await res.json();
        if (data.view_url) {
            window.location.href = data.view_url;
        } else {
            window.showStackPilotToast(data.error || 'Deploy failed.', { variant: 'error' });
        }
    } catch (e) {
        window.showStackPilotToast('Request error: ' + e.message, { variant: 'error' });
    }
}
</script>
@endsection
