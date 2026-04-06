{{--
    Locked feature overlay.

    Usage:
        @include('partials.plan-gate', [
            'feature'     => 'metrics',          // PlanLimits feature key
            'label'       => 'Server Metrics',   // human-readable feature name
            'description' => 'Track CPU, RAM and disk over time.', // optional
        ])

    If the user CAN access the feature, renders nothing and the @slot content shows.
    If the user CANNOT, renders the upgrade card instead.

    When used as a block wrapper:
        @includeWhen(!$limits->can('metrics'), 'partials.plan-gate', [...])
        @if($limits->can('metrics'))
            ... actual feature content ...
        @endif
--}}

@php
    $requiredPlan = $limits->requiredPlanFor($feature);
    $planLabel    = $requiredPlan ? ucfirst($requiredPlan) : 'a higher';
    $planColors   = [
        'starter'  => ['border' => 'border-blue-500/30',   'bg' => 'bg-blue-500/5',   'badge' => 'bg-blue-500/20 text-blue-300',   'btn' => 'bg-blue-500 hover:bg-blue-400'],
        'pro'      => ['border' => 'border-emerald-500/30', 'bg' => 'bg-emerald-500/5', 'badge' => 'bg-emerald-500/20 text-emerald-300', 'btn' => 'bg-emerald-500 hover:bg-emerald-400'],
        'business' => ['border' => 'border-purple-500/30', 'bg' => 'bg-purple-500/5', 'badge' => 'bg-purple-500/20 text-purple-300', 'btn' => 'bg-purple-500 hover:bg-purple-400'],
    ];
    $colors = $planColors[$requiredPlan] ?? $planColors['pro'];
@endphp

<div class="rounded-xl border {{ $colors['border'] }} {{ $colors['bg'] }} p-6 flex flex-col sm:flex-row items-start sm:items-center gap-4">
    {{-- Lock icon --}}
    <div class="flex items-center justify-center h-10 w-10 shrink-0 rounded-lg border {{ $colors['border'] }} {{ $colors['bg'] }}">
        <svg class="h-5 w-5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/>
        </svg>
    </div>

    {{-- Text --}}
    <div class="flex-1 min-w-0">
        <div class="flex items-center gap-2 flex-wrap">
            <p class="text-sm font-semibold text-slate-200">{{ $label ?? ucfirst(str_replace('_', ' ', $feature)) }}</p>
            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider {{ $colors['badge'] }}">
                {{ $planLabel }} plan
            </span>
        </div>
        <p class="mt-0.5 text-xs text-slate-400">
            {{ $description ?? 'Upgrade to the ' . $planLabel . ' plan to unlock this feature.' }}
        </p>
    </div>

    {{-- CTA --}}
    <a href="{{ route('pricing') }}"
       class="shrink-0 inline-flex items-center gap-1.5 rounded-lg {{ $colors['btn'] }} px-4 py-2 text-xs font-semibold text-slate-950 transition-colors">
        Upgrade to {{ $planLabel }}
        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/>
        </svg>
    </a>
</div>
