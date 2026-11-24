@php
    /** @var \App\Models\Team|null $activeBillingTeam */
    $t = $activeBillingTeam ?? null;
    $expiresAt = $t?->plan_expires_at;
    $graceEnds = $t?->plan_grace_ends_at;
    $plan = (string) ($t?->plan ?? 'free');
    $isExpired = $plan !== 'free' && $expiresAt && $expiresAt->isPast();
    $daysLeft = ($plan !== 'free' && $expiresAt && $expiresAt->isFuture())
        ? now()->diffInDays($expiresAt)
        : null;
    $isExpiringSoon = $daysLeft !== null && $daysLeft <= 7;
@endphp

@if($t && ($isExpired || $isExpiringSoon))
    <div class="mb-6 rounded-xl border {{ $isExpired ? 'border-red-500/30 bg-red-500/10' : 'border-amber-500/30 bg-amber-500/10' }} px-4 py-3">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-start gap-2.5">
                <svg class="h-4 w-4 mt-0.5 shrink-0 {{ $isExpired ? 'text-red-300' : 'text-amber-300' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                </svg>
                <div class="text-sm">
                    @if($isExpired)
                        <p class="font-medium text-slate-100">
                            {!! __('Your :plan plan expired for :team.', ['plan' => '<span class="capitalize">'.e($plan).'</span>', 'team' => '<span class="text-slate-200">'.e($t->name).'</span>']) !!}
                        </p>
                        <p class="mt-0.5 text-xs text-slate-300/80">
                            You’re currently on Free limits. @if($graceEnds) Your data is kept until {{ $graceEnds->format('M j, Y') }}. @endif Renew to restore paid features.
                        </p>
                    @else
                        <p class="font-medium text-slate-100">
                            {!! __('Your :plan plan for :team expires :when.', ['plan' => '<span class="capitalize">'.e($plan).'</span>', 'team' => '<span class="text-slate-200">'.e($t->name).'</span>', 'when' => e($expiresAt->diffForHumans())]) !!}
                        </p>
                        <p class="mt-0.5 text-xs text-slate-300/80">
                            {{ __('Renew now to avoid dropping to Free limits.') }}
                        </p>
                    @endif
                </div>
            </div>

            <a href="{{ route('billing.index', ['team' => $t->id]) }}#billing-plans"
               class="shrink-0 rounded-lg {{ $isExpired ? 'bg-red-500 hover:bg-red-400' : 'bg-amber-500 hover:bg-amber-400' }} px-3 py-1.5 text-xs font-semibold text-slate-950 transition-colors">
                {{ __('Renew now →') }}
            </a>
        </div>
    </div>
@endif

