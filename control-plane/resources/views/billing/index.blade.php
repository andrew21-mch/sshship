@extends('layouts.app')
@section('title', 'Billing')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Billing & subscription</h1>
            <p class="mt-1 text-sm text-slate-400">Subscriptions are per <strong class="text-slate-300">workspace</strong> (team). Limits for the app follow your <a href="{{ route('dashboard') }}" class="text-emerald-400 hover:underline">active workspace</a>.</p>
        </div>
        <div class="flex items-center gap-3">
            @if($ownedTeams->count() > 1)
            <form method="get" action="{{ route('billing.index') }}" class="shrink-0">
                <label class="sr-only">Workspace</label>
                <select name="team" onchange="this.form.submit()" class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-xs text-slate-200">
                    @foreach($ownedTeams as $t)
                        <option value="{{ $t->id }}" @selected($t->id === $billTeam->id)>{{ $t->name }}</option>
                    @endforeach
                </select>
            </form>
            @endif

            <a href="{{ route('billing.payments', ['team' => $billTeam->id]) }}"
               class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-xs text-slate-200 hover:bg-slate-700 transition-colors">
                Payments →
            </a>
        </div>
    </div>

    @if (session('error'))
        <div class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{{ session('error') }}</div>
    @endif

    @php
        $planColors = [
            'free'     => ['badge' => 'text-slate-400 border-slate-700 bg-slate-800/40', 'bar' => 'bg-slate-500'],
            'starter'  => ['badge' => 'text-blue-300 border-blue-500/40 bg-blue-500/10',     'bar' => 'bg-blue-500'],
            'pro'      => ['badge' => 'text-emerald-300 border-emerald-500/40 bg-emerald-500/10', 'bar' => 'bg-emerald-500'],
            'business' => ['badge' => 'text-purple-300 border-purple-500/40 bg-purple-500/10',  'bar' => 'bg-purple-500'],
        ];
        $pc    = $planColors[$billingLimits->plan()] ?? $planColors['free'];
        $usage = $billingLimits->usageSummary();
        $INF   = PHP_INT_MAX;
        $fmt   = fn($u, $m) => $m >= $INF ? "$u / ∞" : "$u / $m";
        $pct   = fn($u, $m) => $m < $INF ? min(100, round($u / max(1,$m) * 100)) : 0;
    @endphp

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-5">
        <div class="flex items-center justify-between flex-wrap gap-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">{{ $billTeam->name }}</h2>
                @if($subscription && $subscription->onTrial())
                    <p class="text-xs text-amber-400 mt-0.5">Trial ends {{ $subscription->trial_ends_at->diffForHumans() }}</p>
                @elseif($subscription && $subscription->canceled())
                    <p class="text-xs text-red-400 mt-0.5">Cancels {{ $subscription->ends_at?->diffForHumans() }}</p>
                @elseif($billTeam->plan !== 'free')
                    <p class="text-xs text-slate-500 mt-0.5">Renews {{ $billTeam->plan_expires_at?->format('M j, Y') }}</p>
                @endif
            </div>
            <span class="rounded-full border px-3 py-1 text-xs font-bold uppercase tracking-wider {{ $pc['badge'] }}">
                {{ ucfirst($billingLimits->plan()) }}
            </span>
        </div>

        <div class="space-y-3">
            @foreach([
                ['Servers',    $usage['servers_used'],  $usage['servers_max']],
                ['Projects',   $usage['projects_used'], $usage['projects_max']],
                ['Deployments this month', $usage['deploys_used'], $usage['deploys_max']],
            ] as [$label, $used, $max])
            @php $p = $pct($used, $max); @endphp
            <div class="space-y-1">
                <div class="flex items-center justify-between text-xs">
                    <span class="text-slate-400">{{ $label }}</span>
                    <span class="text-slate-300 font-medium">{{ $fmt($used, $max) }}</span>
                </div>
                <div class="h-1.5 w-full rounded-full bg-slate-800 overflow-hidden">
                    @if($max < $INF)
                        <div class="h-full rounded-full {{ $p >= 90 ? 'bg-red-500' : ($p >= 70 ? 'bg-amber-500' : $pc['bar']) }} transition-all" style="width: {{ $p }}%"></div>
                    @else
                        <div class="h-full w-8 rounded-full {{ $pc['bar'] }} opacity-30"></div>
                    @endif
                </div>
            </div>
            @endforeach
        </div>

        <div class="flex flex-wrap gap-3 pt-2 border-t border-slate-800">
            @if($billingLimits->isFree())
                <a href="{{ route('pricing') }}" class="inline-flex items-center gap-2 rounded-lg bg-emerald-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">Compare plans →</a>
            @endif
        </div>
    </div>

    @if($billingLimits->isFree() || $billingLimits->isStarter())
    <div>
        <h2 class="text-sm font-semibold text-slate-300 mb-4">Upgrade this workspace</h2>
        <div class="flex items-center gap-3 mb-5">
            <div class="inline-flex items-center gap-1 rounded-full border border-slate-700 bg-slate-900 p-1 text-xs">
                <button type="button" id="btn-monthly" onclick="setBilling('monthly')" class="rounded-full px-4 py-1.5 font-medium transition-colors bg-slate-700 text-slate-50">Monthly</button>
                <button type="button" id="btn-yearly" onclick="setBilling('yearly')" class="rounded-full px-4 py-1.5 font-medium transition-colors text-slate-400 hover:text-slate-200">Yearly <span class="ml-1 text-emerald-400 font-semibold">–20%</span></button>
            </div>
        </div>

        <div class="grid sm:grid-cols-3 gap-4">
            @foreach($plans->where('code','!=','free') as $p)
                @if($p->code === $billingLimits->plan()) @continue @endif
                @php
                    $monthly = $p->prices->firstWhere('interval','monthly')?->usd_cents;
                    $yearly  = $p->prices->firstWhere('interval','yearly')?->usd_cents;
                    $usdM = $monthly ? ($monthly/100) : null;
                    $usdY = $yearly ? ($yearly/100) : null;
                    $xafRate = $fx['XAF']->rate ?? null;
                    $eurRate = $fx['EUR']->rate ?? null;
                    $gbpRate = $fx['GBP']->rate ?? null;
                    $xafM = ($usdM && $xafRate) ? round($usdM * (float)$xafRate) : null;
                    $eurM = ($usdM && $eurRate) ? round($usdM * (float)$eurRate, 2) : null;
                    $gbpM = ($usdM && $gbpRate) ? round($usdM * (float)$gbpRate, 2) : null;
                    $btnClass = match($p->code) {
                        'starter' => 'bg-blue-500 hover:bg-blue-400',
                        'pro' => 'bg-emerald-500 hover:bg-emerald-400',
                        default => 'bg-purple-500 hover:bg-purple-400',
                    };
                    $textClass = match($p->code) {
                        'starter' => 'text-blue-400',
                        'pro' => 'text-emerald-400',
                        default => 'text-purple-400',
                    };
                @endphp
                <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 flex flex-col">
                    <p class="text-xs font-semibold {{ $textClass }} uppercase tracking-wider">{{ $p->name }}</p>
                    <div class="mt-2 flex items-baseline gap-2">
                        <span class="monthly-price text-3xl font-bold text-slate-50 font-mono">{{ $usdM ? ('$'.number_format($usdM,2)) : '—' }}</span>
                        <span class="yearly-price hidden text-3xl font-bold text-slate-50 font-mono">{{ $usdY ? ('$'.number_format(($usdY/12),2)) : '—' }}</span>
                        <span class="text-slate-400 text-sm">/mo</span>
                    </div>
                    <p class="text-[11px] text-slate-500 mt-1">
                        {{ $xafM ? (number_format($xafM).' XAF') : 'XAF —' }}
                        · {{ $eurM ? ('€'.number_format($eurM,2)) : 'EUR —' }}
                        · {{ $gbpM ? ('£'.number_format($gbpM,2)) : 'GBP —' }}
                    </p>
                    <div class="mt-5 space-y-2">
                        <a href="{{ route('billing.checkout', [$billTeam, $p->code, 'monthly']) }}" class="monthly-link block w-full rounded-lg {{ $btnClass }} px-4 py-2 text-center text-xs font-semibold text-slate-950 transition-colors">Pay with Mobile Money</a>
                        <a href="{{ route('billing.checkout', [$billTeam, $p->code, 'yearly']) }}" class="yearly-link hidden block w-full rounded-lg {{ $btnClass }} px-4 py-2 text-center text-xs font-semibold text-slate-950 transition-colors">Pay with Mobile Money</a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @endif

</div>
<script>
function setBilling(mode) {
    const yearly = mode === 'yearly';
    document.querySelectorAll('.monthly-price,.monthly-link').forEach(el => el.classList.toggle('hidden', yearly));
    document.querySelectorAll('.yearly-price,.yearly-note,.yearly-link').forEach(el => el.classList.toggle('hidden', !yearly));
    const m = document.getElementById('btn-monthly'), y = document.getElementById('btn-yearly');
    m.classList.toggle('bg-slate-700',!yearly); m.classList.toggle('text-slate-50',!yearly); m.classList.toggle('text-slate-400',yearly);
    y.classList.toggle('bg-slate-700',yearly);  y.classList.toggle('text-slate-50',yearly);  y.classList.toggle('text-slate-400',!yearly);
}
</script>
@endsection
