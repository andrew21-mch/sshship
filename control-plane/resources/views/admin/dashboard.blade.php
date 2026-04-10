@extends('layouts.app')
@section('title', 'Admin – Dashboard')

@section('content')
<div class="space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Admin panel</h1>
            <p class="mt-1 text-sm text-slate-400">Platform overview and user management.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.system') }}"
               class="inline-flex items-center gap-2 rounded-lg border border-slate-700 px-4 py-2 text-xs font-medium text-slate-300 hover:bg-slate-800 transition-colors">
                Platform health
            </a>
            <a href="{{ route('admin.vps-reseller.edit') }}"
               class="inline-flex items-center gap-2 rounded-lg border border-slate-700 px-4 py-2 text-xs font-medium text-slate-300 hover:bg-slate-800 transition-colors">
                VPS reseller
            </a>
            <a href="{{ route('admin.openclaw.edit') }}"
               class="inline-flex items-center gap-2 rounded-lg border border-slate-700 px-4 py-2 text-xs font-medium text-slate-300 hover:bg-slate-800 transition-colors">
                OpenClaw
            </a>
            <a href="{{ route('admin.users') }}"
               class="inline-flex items-center gap-2 rounded-lg border border-slate-700 px-4 py-2 text-xs font-medium text-slate-300 hover:bg-slate-800 transition-colors">
                All users →
            </a>
            <a href="{{ route('admin.support-tickets.index') }}"
               class="inline-flex items-center gap-2 rounded-lg border border-slate-700 px-4 py-2 text-xs font-medium text-slate-300 hover:bg-slate-800 transition-colors">
                Support tickets
                @if(($stats['support_open'] ?? 0) > 0)
                    <span class="rounded-full bg-emerald-500/20 px-2 py-0.5 text-[10px] font-bold text-emerald-300">{{ $stats['support_open'] }}</span>
                @endif
            </a>
        </div>
    </div>

    {{-- Stats grid --}}
    @php
    $cards = [
        ['Total users',       $stats['users'],         'text-blue-400',    'M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0'],
        ['New today',         $stats['users_today'],   'text-emerald-400', 'M12 4.5v15m7.5-7.5h-15'],
        ['Servers',           $stats['servers'],       'text-violet-400',  'M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2'],
        ['Projects',          $stats['projects'],      'text-amber-400',   'M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z'],
        ['Open support tickets', $stats['support_open'] ?? 0, 'text-sky-400', 'M8.625 12a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H8.25m9.75 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H15m-9.75 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H3.375m12.75 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h-1.5m-12.75 0h1.5m-1.5 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h9.75m-9.75 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H3.375'],
        ['Total deploys',     $stats['deployments'],   'text-rose-400',    'M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12'],
        ['Deploys today',     $stats['deploys_today'], 'text-cyan-400',    'M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z'],
    ];
    @endphp

    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        @foreach($cards as [$label, $value, $color, $icon])
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 flex items-center gap-4">
            <div class="h-10 w-10 rounded-lg bg-slate-800 flex items-center justify-center shrink-0">
                <svg class="h-5 w-5 {{ $color }}" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/>
                </svg>
            </div>
            <div>
                <p class="text-2xl font-bold text-slate-50">{{ number_format($value) }}</p>
                <p class="text-xs text-slate-500 mt-0.5">{{ $label }}</p>
            </div>
        </div>
        @endforeach
    </div>

    {{-- Plan breakdown --}}
    <div class="grid sm:grid-cols-2 gap-4">
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
            <h2 class="text-sm font-semibold text-slate-200 mb-4">Users by plan</h2>
            @php
            $planColors = ['free' => 'bg-slate-500', 'starter' => 'bg-blue-500', 'pro' => 'bg-emerald-500', 'business' => 'bg-purple-500'];
            $total = max(1, array_sum($planBreakdown));
            @endphp
            <div class="space-y-3">
                @foreach(['free','starter','pro','business'] as $plan)
                @php $count = $planBreakdown[$plan] ?? 0; $pct = round($count / $total * 100); @endphp
                <div class="space-y-1">
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-slate-400 capitalize">{{ $plan }}</span>
                        <span class="text-slate-300 font-medium">{{ $count }} <span class="text-slate-600">({{ $pct }}%)</span></span>
                    </div>
                    <div class="h-1.5 w-full rounded-full bg-slate-800 overflow-hidden">
                        <div class="h-full rounded-full {{ $planColors[$plan] }}" style="width: {{ $pct }}%"></div>
                    </div>
                </div>
                @endforeach
            </div>
        </div>

        {{-- Recent signups --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-800">
                <h2 class="text-sm font-semibold text-slate-200">Recent signups</h2>
            </div>
            <ul class="divide-y divide-slate-800/60">
                @foreach($recentUsers as $u)
                <li class="px-5 py-3 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-medium text-slate-200 truncate">{{ $u->name }}</p>
                        <p class="text-[11px] text-slate-500 truncate">{{ $u->email }}</p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        @php $pc = ['free'=>'text-slate-500','starter'=>'text-blue-400','pro'=>'text-emerald-400','business'=>'text-purple-400']; @endphp
                        <span class="text-[10px] font-semibold uppercase {{ $pc[$u->plan ?? 'free'] ?? 'text-slate-500' }}">{{ $u->plan ?? 'free' }}</span>
                        <a href="{{ route('admin.users.show', $u) }}" class="text-[10px] text-slate-500 hover:text-slate-300 transition-colors">View →</a>
                    </div>
                </li>
                @endforeach
            </ul>
        </div>
    </div>

</div>
@endsection
