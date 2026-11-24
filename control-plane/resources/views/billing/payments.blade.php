@extends('layouts.app')
@section('title', 'Payments')

@section('content')
<div class="w-full space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">{{ __('Payments') }}</h1>
            <p class="mt-1 text-sm text-slate-400">History for this workspace (team).</p>
        </div>

        <div class="flex items-center gap-3">
            @if($ownedTeams->count() > 1)
            <form method="get" action="{{ route('billing.payments') }}" class="shrink-0">
                <label class="sr-only">{{ __('Workspace') }}</label>
                <select name="team" onchange="this.form.submit()" class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-xs text-slate-200">
                    @foreach($ownedTeams as $t)
                        <option value="{{ $t->id }}" @selected($t->id === $billTeam->id)>{{ $t->name }}</option>
                    @endforeach
                </select>
            </form>
            @endif

            @php
                $storedPlan = (string) ($billTeam->plan ?? 'free');
                $canRenew = $storedPlan !== 'free'
                    && $billTeam->plan_expires_at
                    && (
                        $billTeam->plan_expires_at->isPast()
                        || $billTeam->plan_expires_at->lte(now()->addDays(14))
                    );
            @endphp

            @if($canRenew)
                <a href="{{ route('billing.checkout', [$billTeam, $storedPlan, 'monthly']) }}"
                   class="btn-primary-sm">
                    Renew {{ ucfirst($storedPlan) }} →
                </a>
            @endif

            <a href="{{ route('billing.index', ['team' => $billTeam->id]) }}#billing-plans"
               class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-xs text-slate-200 hover:bg-slate-700 transition-colors">
                {{ __('← Billing') }}
            </a>
        </div>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        @if($payments->isEmpty())
            <div class="py-16 text-center">
                <p class="text-sm text-slate-400">{{ __('No payments yet.') }}</p>
            </div>
        @else
            <table class="w-full text-sm">
                <thead class="bg-slate-800/50 border-b border-slate-800">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider">{{ __('Date') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider">{{ __('Provider') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider">{{ __('Status') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-slate-400 uppercase tracking-wider">{{ __('Plan') }}</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold text-slate-400 uppercase tracking-wider">{{ __('Amount') }}</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold text-slate-400 uppercase tracking-wider">{{ __('Receipt') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                    @foreach($payments as $p)
                        @php
                            $status = (string) ($p->status ?? '');
                            $badge = match($status) {
                                'paid' => 'text-emerald-300 border-emerald-500/30 bg-emerald-500/10',
                                'pending' => 'text-amber-300 border-amber-500/30 bg-amber-500/10',
                                'failed' => 'text-red-300 border-red-500/30 bg-red-500/10',
                                default => 'text-slate-300 border-slate-700 bg-slate-800/40',
                            };
                            $amt = number_format(((int) $p->amount_cents) / 100, 2);
                        @endphp
                        <tr class="hover:bg-slate-800/30 transition-colors">
                            <td class="px-4 py-3.5 text-xs text-slate-400">
                                {{ $p->paid_at?->format('M j, Y H:i') ?? $p->created_at?->format('M j, Y H:i') ?? '—' }}
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="text-slate-200 font-medium">{{ strtoupper((string) $p->provider) }}</div>
                                @if($p->provider_reference)
                                    <div class="text-[11px] text-slate-500 font-mono break-all">{{ $p->provider_reference }}</div>
                                @elseif($p->provider_resource_id)
                                    <div class="text-[11px] text-slate-500 font-mono break-all">{{ $p->provider_resource_id }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3.5">
                                <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium {{ $badge }}">
                                    {{ $status !== '' ? strtoupper($status) : '—' }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5 text-xs text-slate-300">
                                <div class="font-medium text-slate-200">{{ ucfirst((string) $p->plan_code) }}</div>
                                <div class="text-[11px] text-slate-500">{{ (string) $p->interval }}</div>
                            </td>
                            <td class="px-4 py-3.5 text-right text-slate-200 font-medium tabular-nums">
                                {{ $amt }} {{ strtoupper((string) $p->currency) }}
                            </td>
                            <td class="px-4 py-3.5 text-right">
                                <a href="{{ route('billing.payments.receipt', $p) }}"
                                   class="text-xs text-emerald-400 hover:text-emerald-300 transition-colors">
                                    {{ __('Download') }}
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div>
        {{ $payments->links() }}
    </div>
</div>
@endsection

