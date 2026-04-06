@extends('layouts.app')

@section('title', 'VPS Orders')

@section('content')
<div class="max-w-5xl">
    <div class="flex items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-slate-100">VPS orders</h1>
            <p class="mt-1 text-sm text-slate-400">
                Buy a Contabo VPS with an SSH public key. Provisioning runs in the background.
            </p>
        </div>
        <a href="{{ route('vps-orders.create', $team ? ['team' => $team->id] : []) }}"
           class="shrink-0 inline-flex items-center rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
            Buy VPS →
        </a>
    </div>

    <div class="mt-6 overflow-hidden rounded-xl border border-slate-800 bg-slate-950/40">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-900/70 border-b border-slate-800">
                <tr class="text-left text-slate-400">
                    <th class="px-4 py-3 font-medium">Order</th>
                    <th class="px-4 py-3 font-medium">Plan</th>
                    <th class="px-4 py-3 font-medium">Region</th>
                    <th class="px-4 py-3 font-medium">Status</th>
                    <th class="px-4 py-3 font-medium">IPv4</th>
                    <th class="px-4 py-3 font-medium text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-800/70">
                @forelse($orders as $o)
                    <tr class="hover:bg-slate-900/30">
                        <td class="px-4 py-3 text-slate-200 font-medium">#{{ $o->id }}</td>
                        <td class="px-4 py-3 text-slate-300">{{ $o->plan_code }}</td>
                        <td class="px-4 py-3 text-slate-400">{{ $o->region }}</td>
                        <td class="px-4 py-3">
                            @php
                                $pill = match($o->status) {
                                    'ready' => 'bg-emerald-500/10 text-emerald-300 border-emerald-500/20',
                                    'failed' => 'bg-red-500/10 text-red-300 border-red-500/20',
                                    'paid', 'provisioning' => 'bg-sky-500/10 text-sky-300 border-sky-500/20',
                                    default => 'bg-slate-500/10 text-slate-300 border-slate-500/20',
                                };
                            @endphp
                            <span class="inline-flex items-center rounded-full border px-2 py-1 text-xs font-semibold {{ $pill }}">
                                {{ str_replace('_', ' ', $o->status) }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-slate-200 font-mono text-xs">{{ $o->ipv4 ?? '—' }}</td>
                        <td class="px-4 py-3 text-right">
                            @if($o->isReady())
                                <a href="{{ route('servers.create', ['ip' => $o->ipv4]) }}"
                                   class="inline-flex items-center rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-semibold text-slate-200 hover:bg-slate-800 transition-colors">
                                    Add server →
                                </a>
                            @else
                                <span class="text-xs text-slate-600">—</span>
                            @endif
                        </td>
                    </tr>
                    @if($o->status === 'failed' && $o->error_message)
                        <tr class="bg-slate-950/60">
                            <td colspan="6" class="px-4 py-3 text-xs text-red-300">
                                <span class="font-semibold">Error:</span> {{ $o->error_message }}
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">
                            No VPS orders yet.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

