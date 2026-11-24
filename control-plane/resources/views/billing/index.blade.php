@extends('layouts.app')
@section('title', 'Billing')

@section('content')
<div class="w-full space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Billing & subscription</h1>
            <p class="mt-1 text-sm text-slate-400">Subscriptions are per <strong class="text-slate-300">workspace</strong> (team). Limits for the app follow your <a href="{{ route('dashboard') }}" class="text-emerald-400 hover:underline">active workspace</a>.</p>
        </div>
        <div class="flex items-center gap-3">
            @if($ownedTeams->count() > 1)
            <form method="get" action="{{ route('billing.index') }}" class="shrink-0">
                <label class="sr-only">Workspace</label>
                <select name="team" data-auto-submit-select class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-xs text-slate-200">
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

    @if (session('status'))
        <div class="rounded-lg border border-slate-700 bg-slate-900/60 px-4 py-3 text-sm text-slate-300">{{ session('status') }}</div>
    @endif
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
                @elseif($billTeam->plan !== 'free' && $billTeam->plan_expires_at)
                    @if($billTeam->plan_expires_at->isPast())
                        <p class="text-xs text-red-400 mt-0.5">Expired {{ $billTeam->plan_expires_at->format('M j, Y') }}</p>
                    @elseif($billTeam->plan_expires_at->lte(now()->addDays(14)))
                        <p class="text-xs text-amber-400 mt-0.5">Expires {{ $billTeam->plan_expires_at->format('M j, Y') }} — renew below</p>
                    @else
                        <p class="text-xs text-slate-500 mt-0.5">Expires {{ $billTeam->plan_expires_at->format('M j, Y') }}</p>
                    @endif
                    <form method="POST" action="{{ route('billing.reminders', $billTeam) }}" class="mt-1.5">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="enabled" value="{{ $billTeam->renewal_reminders_enabled ? 0 : 1 }}">
                        <button type="submit" class="text-[11px] text-slate-500 hover:text-slate-300 underline-offset-2 hover:underline">
                            {{ $billTeam->renewal_reminders_enabled ? 'Renewal reminders on (7, 3, 1 days before) · turn off' : 'Renewal reminders off · turn on' }}
                        </button>
                    </form>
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

        @php
            $storedPlan = (string) ($billTeam->plan ?? 'free');
            $canRenewCurrent = $storedPlan !== 'free'
                && $billTeam->plan_expires_at
                && (
                    $billTeam->plan_expires_at->isPast()
                    || $billTeam->plan_expires_at->lte(now()->addDays(14))
                );
            $renewCheckoutPlan = $storedPlan !== 'free' ? $storedPlan : 'pro';
        @endphp

        <div class="flex flex-wrap gap-3 pt-2 border-t border-slate-800">
            @if($canRenewCurrent)
                <a href="{{ route('billing.checkout', [$billTeam, $renewCheckoutPlan, 'monthly']) }}"
                   class="btn-primary-sm">
                    Renew {{ ucfirst($storedPlan) }} (monthly) →
                </a>
                <a href="{{ route('billing.checkout', [$billTeam, $renewCheckoutPlan, 'yearly']) }}"
                   class="btn-secondary-sm">
                    Renew yearly (−20%)
                </a>
            @elseif($billingLimits->isFree())
                <a href="{{ route('pricing') }}" class="btn-primary-sm">Compare plans →</a>
            @else
                <a href="#billing-plans" class="inline-flex items-center gap-2 rounded-lg border border-slate-700 bg-slate-800 px-4 py-2 text-xs font-semibold text-slate-200 hover:bg-slate-700 transition-colors">
                    Change plan →
                </a>
            @endif
        </div>
    </div>

    @php
        // Show purchase cards for free/starter upgrades, and for renewing/changing any paid plan.
        $showPlanCards = true;
        $sectionTitle = match (true) {
            $canRenewCurrent => 'Renew or change plan',
            $billingLimits->isFree() => 'Upgrade this workspace',
            $billingLimits->isStarter() => 'Upgrade this workspace',
            default => 'Change plan',
        };
        $planRank = ['free' => 0, 'starter' => 1, 'pro' => 2, 'business' => 3];
        $currentRank = $planRank[$billingLimits->plan()] ?? 0;
        // When renewing, treat the stored plan (e.g. Pro) as current even if expiry is near.
        if ($canRenewCurrent) {
            $currentRank = $planRank[$storedPlan] ?? $currentRank;
        }
    @endphp

    @if($showPlanCards)
    <div id="billing-plans" data-billing-scope data-billing-default-mode="monthly">
        <h2 class="text-sm font-semibold text-slate-300 mb-4">{{ $sectionTitle }}</h2>
        <div class="flex items-center gap-3 mb-5">
            <div class="inline-flex items-center gap-1 rounded-full border border-slate-700 bg-slate-900 p-1 text-xs">
                <button type="button" data-billing-mode="monthly" class="rounded-full px-4 py-1.5 font-medium transition-colors bg-slate-700 text-slate-50">Monthly</button>
                <button type="button" data-billing-mode="yearly" class="rounded-full px-4 py-1.5 font-medium transition-colors text-slate-400 hover:text-slate-200">Yearly <span class="ml-1 text-emerald-400 font-semibold">–20%</span></button>
            </div>
        </div>

        <div class="grid sm:grid-cols-3 gap-4">
            @foreach($plans->where('code','!=','free') as $p)
                @php
                    $isCurrent = $p->code === ($canRenewCurrent ? $storedPlan : $billingLimits->plan());
                    $pRank = $planRank[$p->code] ?? 0;
                    // Hide lower plans unless renewing the current one (so Pro can renew Pro).
                    if (! $isCurrent && $pRank < $currentRank) {
                        continue;
                    }
                    $monthly = $p->prices->firstWhere('interval','monthly')?->usd_cents;
                    $yearly  = $p->prices->firstWhere('interval','yearly')?->usd_cents;
                    $usdM = $monthly ? ($monthly/100) : null;
                    $usdY = $yearly ? ($yearly/100) : null;
                    // Local price the payer will actually be charged (fixed price or clean-rounded FX).
                    $localCur = \App\Support\Markets::currency($localCountry);
                    $monthlyRow = $p->prices->firstWhere('interval','monthly');
                    $localQ = ($monthlyRow && $localCur !== 'USD') ? app(\App\Services\Billing\LocalPricing::class)->quote($monthlyRow, $localCur, $p->code) : null;
                    $btnClass = 'bg-sky-500 hover:bg-sky-400';
                    $textClass = match($p->code) {
                        'starter' => 'text-sky-400',
                        'pro' => 'text-sky-300',
                        default => 'text-slate-300',
                    };
                    $ctaLabel = $isCurrent ? 'Renew plan' : 'Continue to checkout';
                    $borderClass = $isCurrent
                        ? 'border-sky-500/40 ring-1 ring-sky-500/20'
                        : 'border-slate-800';
                @endphp
                <div class="rounded-xl border {{ $borderClass }} bg-slate-900/60 p-5 flex flex-col">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-semibold {{ $textClass }} uppercase tracking-wider">{{ $p->name }}</p>
                        @if($isCurrent)
                            <span class="rounded-full border border-sky-500/30 bg-sky-500/10 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-sky-300">Current</span>
                        @endif
                    </div>
                    <div class="mt-2 flex items-baseline gap-2">
                        <span class="monthly-price text-3xl font-bold text-slate-50 font-mono">{{ $usdM ? ('$'.number_format($usdM,2)) : '—' }}</span>
                        <span class="yearly-price hidden text-3xl font-bold text-slate-50 font-mono">{{ $usdY ? ('$'.number_format(($usdY/12),2)) : '—' }}</span>
                        <span class="text-slate-400 text-sm">/mo</span>
                    </div>
                    @if($localQ)
                        <p class="text-[11px] text-slate-500 mt-1">
                            {{ number_format($localQ['amount'], \App\Support\Markets::isZeroDecimal($localQ['currency']) ? 0 : 2) }} {{ $localQ['currency'] }} / month in {{ \App\Support\Markets::name($localCountry) }}
                        </p>
                    @endif
                    <p class="mt-3 text-[11px] text-slate-500 leading-relaxed">Mobile Money, local card or international card at checkout.</p>
                    <div class="mt-4 space-y-2">
                        <a href="{{ route('billing.checkout', [$billTeam, $p->code, 'monthly']) }}" class="monthly-link block w-full rounded-lg {{ $btnClass }} px-4 py-2 text-center text-xs font-semibold text-slate-950 transition-colors">{{ $ctaLabel }}</a>
                        <a href="{{ route('billing.checkout', [$billTeam, $p->code, 'yearly']) }}" class="yearly-link hidden block w-full rounded-lg {{ $btnClass }} px-4 py-2 text-center text-xs font-semibold text-slate-950 transition-colors">{{ $ctaLabel }}</a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @endif

</div>
@endsection
