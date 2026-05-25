@extends('layouts.app')

@section('title', 'Servers')
@section('description', 'Manage the VPS servers connected to your StackPilot account.')

@section('breadcrumb')
    <span class="text-sm text-slate-400">Servers</span>
@endsection

@section('topbar-actions')
    <a href="{{ route('servers.create') }}"
       class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
        </svg>
        Add server
    </a>
@endsection

@section('content')
<div class="w-full space-y-6">

    <div>
        <h1 class="text-xl font-semibold text-slate-50">Servers</h1>
        <p class="mt-1 text-sm text-slate-400">
            Connect Linux VPS targets via SSH keys. All private keys are encrypted at rest.
            <a href="{{ route('vps') }}" class="text-emerald-400/90 hover:text-emerald-300">Need a VPS? Compare providers →</a>
        </p>
    </div>

    @if ($servers->isEmpty())
        <div class="rounded-xl border border-dashed border-slate-700 bg-slate-900/40 py-16 text-center">
            <div class="mx-auto mb-4 h-12 w-12 rounded-full bg-slate-800 flex items-center justify-center">
                <svg class="h-6 w-6 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01" />
                </svg>
            </div>
            <p class="text-sm text-slate-400">No servers yet.</p>
            <a href="{{ route('vps') }}"
               class="mt-3 inline-flex text-xs text-sky-400 hover:text-sky-300 transition-colors">
                Compare VPS providers (APIs & pricing) →
            </a>
            <a href="{{ route('servers.create') }}"
               class="mt-4 inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Connect your first VPS
            </a>
        </div>
    @else
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-800 text-xs text-slate-500">
                        <th class="px-5 py-3 text-left font-medium">Name</th>
                        <th class="px-5 py-3 text-left font-medium">Host</th>
                        <th class="px-5 py-3 text-left font-medium">User</th>
                        <th class="px-5 py-3 text-left font-medium">Port</th>
                        <th class="px-5 py-3 text-right font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                @foreach ($servers as $server)
                    <tr class="hover:bg-slate-800/30 transition-colors">
                        <td class="px-5 py-3 font-medium text-xs">
                            <a href="{{ route('servers.show', $server) }}" class="text-slate-100 hover:text-emerald-300 transition-colors">
                                {{ $server->name }}
                            </a>
                        </td>
                        <td class="px-5 py-3 font-mono text-xs text-slate-300">{{ $server->host }}</td>
                        <td class="px-5 py-3 font-mono text-xs text-slate-400">{{ $server->ssh_user }}</td>
                        <td class="px-5 py-3 text-xs text-slate-400">{{ $server->port }}</td>
                        <td class="px-5 py-3">
                            <div class="flex items-center justify-end gap-2">
                                <a href="{{ route('servers.show', $server) }}"
                                   class="inline-flex items-center gap-1 rounded-lg border border-slate-700 px-2.5 py-1 text-[11px] text-slate-300 hover:border-slate-500 hover:text-slate-100 transition-colors">
                                    View
                                </a>
                                <button type="button"
                                        data-test-ssh="{{ $server->public_id }}"
                                        class="inline-flex items-center gap-1 rounded-lg border border-slate-700 px-2.5 py-1 text-[11px] text-slate-300 hover:border-emerald-500/50 hover:text-emerald-300 transition-colors">
                                    Test SSH
                                </button>
                                <a href="{{ route('servers.edit', $server) }}"
                                   class="inline-flex items-center gap-1 rounded-lg border border-slate-700 px-2.5 py-1 text-[11px] text-slate-300 hover:border-slate-500 hover:text-slate-100 transition-colors">
                                    Edit
                                </a>
                                <form method="POST" action="{{ route('servers.destroy', $server) }}"
                                      onsubmit="return confirm('Delete this server? Projects targeting it will stop working.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="inline-flex items-center gap-1 rounded-lg border border-red-500/30 px-2.5 py-1 text-[11px] text-red-400 hover:border-red-500/60 hover:text-red-300 transition-colors">
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <div>{{ $servers->links() }}</div>
    @endif
</div>
@endsection
