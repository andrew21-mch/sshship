@extends('layouts.app')
@section('title', 'API tokens')

@section('breadcrumb')
    <span class="text-sm text-slate-400">API tokens</span>
@endsection

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-50">API tokens</h1>
        <p class="mt-1 text-sm text-slate-400">
            Personal access tokens let CI/CD pipelines and scripts trigger deployments via the REST API.
        </p>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    {{-- Show new token once --}}
    @if (session('new_token'))
        <div class="rounded-xl border border-amber-500/40 bg-amber-500/10 p-4 space-y-2">
            <p class="text-xs font-semibold text-amber-300">Your new token — copy it now, it won't be shown again:</p>
            <div class="flex items-center gap-2">
                <code id="new-token-val"
                      class="flex-1 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs font-mono text-slate-100 break-all select-all">{{ session('new_token') }}</code>
                <button onclick="copyToken()"
                        class="shrink-0 rounded-lg border border-slate-700 px-3 py-2 text-xs text-slate-300 hover:bg-slate-800 transition-colors">
                    Copy
                </button>
            </div>
        </div>
    @endif

    {{-- Create form --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-4">
        <h2 class="text-sm font-semibold text-slate-200">Create new token</h2>
        <form method="POST" action="{{ route('tokens.store') }}" class="space-y-4">
            @csrf
            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="token-name">Token name</label>
                <input id="token-name" name="name" type="text" required placeholder="GitHub Actions – production"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                @error('name')<p class="text-xs text-red-400 mt-1">{{ $message }}</p>@enderror
            </div>

            <div class="space-y-2">
                <label class="block text-xs font-medium text-slate-300">Permissions</label>
                @php
                    $abilities = \App\Http\Controllers\Dashboard\ApiTokenWebController::ABILITIES;
                @endphp
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    @foreach ($abilities as $key => $description)
                        @php [$label, $desc] = explode(' — ', $description, 2); @endphp
                        <label class="flex items-start gap-3 rounded-lg border border-slate-700 bg-slate-950/50 px-3.5 py-3 cursor-pointer hover:border-emerald-600/40 transition-colors has-[:checked]:border-emerald-500/50 has-[:checked]:bg-emerald-500/5">
                            <input type="checkbox" name="abilities[]" value="{{ $key }}" {{ $key === 'deploy' ? 'checked' : '' }}
                                   class="mt-0.5 h-3.5 w-3.5 rounded border-slate-600 bg-slate-900 text-emerald-500 focus:ring-emerald-500/30">
                            <div>
                                <p class="text-xs font-semibold text-slate-200">{{ $label }}</p>
                                <p class="text-[11px] text-slate-500 mt-0.5">{{ $desc }}</p>
                            </div>
                        </label>
                    @endforeach
                </div>
                @error('abilities')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>

            <button type="submit"
                    class="rounded-lg bg-emerald-500 px-4 py-2.5 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Generate token
            </button>
        </form>
    </div>

    {{-- Token list --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-3.5">
            <h2 class="text-sm font-semibold text-slate-200">Active tokens</h2>
        </div>
        @if ($tokens->isEmpty())
            <div class="px-5 py-10 text-center text-sm text-slate-500">No tokens yet.</div>
        @else
            <ul class="divide-y divide-slate-800/60">
                @foreach ($tokens as $token)
                    <li class="flex items-center justify-between px-5 py-3.5 hover:bg-slate-800/20 transition-colors">
                        <div class="space-y-1">
                            <p class="text-sm font-medium text-slate-200">{{ $token->name }}</p>
                            <div class="flex items-center gap-1.5 flex-wrap">
                                @php
                                    $abs = $token->abilities ?? ['*'];
                                    $badge = in_array('*', $abs) ? ['admin'] : $abs;
                                    $colors = ['read' => 'text-blue-300 bg-blue-500/10 border-blue-500/20', 'deploy' => 'text-amber-300 bg-amber-500/10 border-amber-500/20', 'admin' => 'text-red-300 bg-red-500/10 border-red-500/20'];
                                @endphp
                                @foreach ($badge as $ab)
                                    <span class="inline-flex items-center rounded border px-1.5 py-0.5 text-[10px] font-medium {{ $colors[$ab] ?? 'text-slate-300 bg-slate-500/10 border-slate-500/20' }}">{{ $ab }}</span>
                                @endforeach
                                <span class="text-[11px] text-slate-500">
                                    Created {{ $token->created_at->diffForHumans() }}
                                    @if ($token->last_used_at) · Last used {{ $token->last_used_at->diffForHumans() }}
                                    @else · Never used @endif
                                </span>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('tokens.destroy', $token->id) }}"
                              onsubmit="return confirm('Revoke this token?')">
                            @csrf @method('DELETE')
                            <button type="submit"
                                    class="rounded-lg border border-red-700/50 px-3 py-1.5 text-xs text-red-400 hover:bg-red-500/10 transition-colors">
                                Revoke
                            </button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    {{-- Usage guide --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-4">
        <h2 class="text-sm font-semibold text-slate-200">How to use</h2>
        <div class="space-y-3 text-xs text-slate-400">
            <p>Pass your token as a Bearer header on any API request:</p>
            <pre class="rounded-lg bg-slate-950 border border-slate-800 px-4 py-3 text-slate-300 font-mono overflow-x-auto">curl -X POST {{ url('/api/v1/projects/{id}/deployments') }} \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Accept: application/json"</pre>
            <p>Or trigger a deploy from GitHub Actions — see the <a href="{{ route('docs') }}#ci" class="text-emerald-400 hover:text-emerald-300">CI integration guide</a>.</p>
        </div>
    </div>
</div>

<script>
function copyToken() {
    const val = document.getElementById('new-token-val')?.textContent?.trim();
    if (!val) return;
    navigator.clipboard.writeText(val).then(
        () => window.showStackPilotToast('Token copied to clipboard.', { variant: 'success' }),
        () => window.showStackPilotToast('Could not copy token.', { variant: 'error' })
    );
}
</script>
@endsection
