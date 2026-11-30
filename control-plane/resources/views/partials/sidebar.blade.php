<aside id="app-sidebar"
       aria-label="{{ __('Main navigation') }}"
       class="fixed inset-y-0 left-0 z-50 flex w-72 max-w-[85vw] -translate-x-full flex-col shrink-0 overflow-y-auto border-r border-slate-800/60 bg-slate-900 transition-transform duration-200 ease-out motion-reduce:transition-none lg:static lg:z-auto lg:w-56 lg:max-w-none lg:translate-x-0 lg:bg-slate-900/70 h-full">
    <div class="pointer-events-none absolute inset-0 blue-sprinkle opacity-40" aria-hidden="true"></div>
    {{-- Logo / Brand --}}
    <div class="relative flex items-center gap-2.5 px-4 py-4 border-b border-slate-800/60">
        <img src="{{ asset('brand/sshship-mark.svg') }}" alt="sshship" class="h-7 w-7 shrink-0">
        <span class="flex-1 text-sm font-semibold text-slate-100 tracking-tight">sshship<span class="text-sky-400/80">.cloud</span></span>
        <button type="button" data-mobile-nav-close
                class="lg:hidden -mr-1 rounded-lg p-2 text-slate-400 hover:bg-slate-800 hover:text-slate-100"
                aria-label="{{ __('Close menu') }}">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>

    {{-- Nav links --}}
    <nav class="relative flex flex-col gap-0.5 px-3 py-4 flex-1">
        @php
            $items = [
                ['route' => 'dashboard',        'label' => 'Dashboard',   'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
                ['route' => 'support.index',    'label' => 'Support',     'icon' => 'M8.625 12a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H8.25m9.75 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H15m-9.75 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H3.375m12.75 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h-1.5m-12.75 0h1.5m-1.5 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h9.75m-9.75 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H3.375'],
                ['route' => 'projects.index',   'label' => 'Projects',    'icon' => 'M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z'],
                ['route' => 'servers.index',    'label' => 'Servers',     'icon' => 'M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2'],
                ['route' => 'observatory.handoff', 'label' => 'Observatory', 'icon' => 'M3.75 3v11.25A2.25 2.25 0 006 16.5h2.25M3.75 3h-1.5m1.5 0h16.5m0 0h1.5m-1.5 0v11.25A2.25 2.25 0 0118 16.5h-2.25m-7.5 0h7.5m-7.5 0l-1 3m8.5-3l1 3m0 0l.5 1.5m-.5-1.5h-9.5m0 0l-.5 1.5', 'gate' => 'metrics', 'external_handoff' => true],
                ['route' => 'monitoring.index', 'label' => 'Alert delivery', 'icon' => 'M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0', 'query' => ['settings' => 1]],
                ['route' => 'storage.index',   'label' => 'Storage',     'icon' => 'M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 2.625c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125m16.5 2.625c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125'],
                ['route' => 'runners.index',   'label' => 'Runners',     'icon' => 'M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 010 1.972l-11.54 6.347a1.125 1.125 0 01-1.667-.986V5.653z'],
                ['route' => 'db-migrations.index','label' => 'DB migrate',  'icon' => 'M4.5 6.75A2.25 2.25 0 016.75 4.5h10.5A2.25 2.25 0 0119.5 6.75v10.5A2.25 2.25 0 0117.25 19.5H6.75A2.25 2.25 0 014.5 17.25V6.75zM7.5 9h9M7.5 12h9M7.5 15h6'],
                ['route' => 'deployments.index','label' => 'Deployments', 'icon' => 'M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12'],
                ['route' => 'domains.index',    'label' => 'Domains & HTTPS', 'icon' => 'M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z'],
                ['route' => 'uptime.index',     'label' => 'Uptime setup', 'icon' => 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z'],
                ['route' => 'teams.index',      'label' => 'Teams',       'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
                ['route' => 'audit.index',      'label' => 'Audit log',   'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                ['route' => 'tokens.index',     'label' => 'API tokens',  'icon' => 'M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z'],
                ['route' => 'two-factor.show', 'label' => 'Two-factor',   'icon' => 'M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z'],
                ['route' => 'docs',             'label' => 'Docs',         'icon' => 'M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25', 'external' => true],
            ];

            if (\App\Support\VpsReseller::enabled()) {
                array_splice($items, 3, 0, [[
                    'route' => 'vps-orders.index',
                    'label' => 'VPS orders',
                    'icon' => 'M3 7.5h18M3 12h18M3 16.5h18',
                ]]);
            }

            // Features hidden from the product (SSHSHIP_HIDDEN_FEATURES) get no menu entry.
            $hiddenRoutes = [
                'storage.index'       => 'object_storage',
                'runners.index'       => 'github_runners',
                'db-migrations.index' => 'db_migrations',
            ];
            $items = array_values(array_filter($items, static fn ($i) => ! (
                isset($hiddenRoutes[$i['route'] ?? '']) && \App\Support\Features::hidden($hiddenRoutes[$i['route']])
            )));

            // Drop Observatory nav when URL is not configured; fall back to Blade settings.
            if (! config('stackpilot.observatory_url')) {
                $items = array_values(array_filter($items, static fn ($i) => ($i['route'] ?? '') !== 'observatory.handoff'));
            }
        @endphp

        @php
            // Map sidebar routes to their plan feature gate (null = always visible)
            $planGates = [
                'monitoring.index'   => 'metrics',
                'observatory.handoff'=> 'metrics',
                'teams.index'        => 'teams',
                'audit.index'        => 'audit_log',
                'tokens.index'       => 'api_tokens',
                'storage.index'      => 'object_storage',
                'runners.index'      => 'github_runners',
            ];
        @endphp

        @foreach ($items as $item)
            @php
                $active    = request()->routeIs($item['route'].'*')
                    || ($item['route'] === 'uptime.index' && request()->routeIs('status-pages.*'))
                    || (!empty($item['query']['settings']) && request()->routeIs('monitoring.*') && request()->boolean('settings'));
                $gate      = $item['gate'] ?? ($planGates[$item['route']] ?? null);
                $locked    = $gate && $limits->cannot($gate);
                $reqPlan   = $locked ? ucfirst($limits->requiredPlanFor($gate) ?? 'higher') : null;
                $href      = route($item['route'], $item['query'] ?? []);
            @endphp

            @if($locked)
                <a href="{{ route('pricing') }}"
                   title="{{ __('Upgrade to :plan to unlock :feature', ['plan' => $reqPlan, 'feature' => __($item['label'])]) }}"
                   class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-slate-600 cursor-pointer hover:bg-slate-800/50 transition-colors">
                    <svg class="h-4 w-4 shrink-0 text-slate-700" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                    </svg>
                    <span class="flex-1">{{ __($item['label']) }}</span>
                    <svg class="h-3 w-3 text-slate-700 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75"/>
                        <rect x="3" y="10.5" width="18" height="11.25" rx="2.25"/>
                    </svg>
                </a>
            @else
                <a href="{{ $href }}"
                   @if(!empty($item['external'])) target="_blank" rel="noopener" @endif
                   class="group flex items-center gap-3 rounded-lg px-3 py-2.5 lg:py-2 text-sm font-medium transition-colors
                          {{ $active ? 'bg-sky-500/10 text-sky-200 ring-1 ring-inset ring-sky-500/20' : 'text-slate-400 hover:bg-slate-800 hover:text-slate-100' }}">
                    <svg class="h-4 w-4 shrink-0 {{ $active ? 'text-sky-400' : 'text-slate-500 group-hover:text-slate-300' }}"
                         fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                    </svg>
                    <span class="flex-1">{{ __($item['label']) }}</span>
                    @if(!empty($item['external']) || !empty($item['external_handoff']))
                        <svg class="h-3 w-3 text-slate-600 opacity-0 group-hover:opacity-100 transition-opacity" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>
                    @endif
                </a>
            @endif
        @endforeach
    </nav>

    {{-- Bottom: billing + profile + admin + logout --}}
    <div class="relative px-3 pb-4 border-t border-slate-800/60 pt-3 space-y-0.5">
        {{-- Billing --}}
        <a href="{{ route('billing.index') }}"
           class="group flex items-center gap-3 rounded-lg px-3 py-2.5 lg:py-2 text-sm font-medium transition-colors
                  {{ request()->routeIs('billing.*') ? 'bg-sky-500/10 text-sky-200 ring-1 ring-inset ring-sky-500/20' : 'text-slate-400 hover:bg-slate-800 hover:text-slate-100' }}">
            <svg class="h-4 w-4 shrink-0 {{ request()->routeIs('billing.*') ? 'text-sky-400' : 'text-slate-500 group-hover:text-slate-300' }}" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z"/>
            </svg>
            <span class="flex-1 flex items-center justify-between gap-2">
                Billing
                @php
                    $plan = isset($limits) ? $limits->plan() : (auth()->user()->plan ?? 'free');
                @endphp
                @if($plan !== 'free')
                    <span class="text-[9px] font-bold uppercase tracking-wider
                        {{ $plan === 'starter' ? 'text-sky-400' : ($plan === 'pro' ? 'text-emerald-400' : 'text-blue-400') }}">
                        {{ ucfirst($plan) }}
                    </span>
                @else
                    <span class="text-[9px] font-bold uppercase tracking-wider text-amber-400">{{ __('Upgrade') }}</span>
                @endif
            </span>
        </a>

        {{-- Profile --}}
        <a href="{{ route('profile.show') }}"
           class="group flex items-center gap-3 rounded-lg px-3 py-2.5 lg:py-2 text-sm font-medium transition-colors
                  {{ request()->routeIs('profile.*') ? 'bg-sky-500/10 text-sky-200 ring-1 ring-inset ring-sky-500/20' : 'text-slate-400 hover:bg-slate-800 hover:text-slate-100' }}">
            <svg class="h-4 w-4 shrink-0 {{ request()->routeIs('profile.*') ? 'text-sky-400' : 'text-slate-500 group-hover:text-slate-300' }}" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />
            </svg>
            {{ __('Profile') }}
        </a>

        {{-- Admin link (only for admins) --}}
        @if(auth()->user()?->isAdmin())
        <a href="{{ route('admin.dashboard') }}"
           class="group flex items-center gap-3 rounded-lg px-3 py-2.5 lg:py-2 text-sm font-medium transition-colors
                  {{ request()->routeIs('admin.dashboard') || request()->routeIs('admin.users*') ? 'bg-amber-500/10 text-amber-300' : 'text-slate-400 hover:bg-slate-800 hover:text-amber-300' }}">
            <svg class="h-4 w-4 shrink-0 text-slate-500 group-hover:text-amber-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/>
            </svg>
            {{ __('Admin panel') }}
        </a>
        <a href="{{ route('admin.support-tickets.index') }}"
           class="group flex items-center gap-3 rounded-lg px-3 py-2.5 lg:py-2 text-sm font-medium transition-colors
                  {{ request()->routeIs('admin.support-tickets*') ? 'bg-amber-500/10 text-amber-300' : 'text-slate-400 hover:bg-slate-800 hover:text-amber-300' }}">
            <svg class="h-4 w-4 shrink-0 text-slate-500 group-hover:text-amber-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H8.25m9.75 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H15m-9.75 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H3.375m12.75 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h-1.5m-12.75 0h1.5m-1.5 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h9.75m-9.75 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H3.375"/>
            </svg>
            {{ __('Support tickets') }}
        </a>
        <a href="{{ route('admin.system') }}"
           class="group flex items-center gap-3 rounded-lg px-3 py-2.5 lg:py-2 text-sm font-medium transition-colors
                  {{ request()->routeIs('admin.system') ? 'bg-amber-500/10 text-amber-300' : 'text-slate-400 hover:bg-slate-800 hover:text-amber-300' }}">
            <svg class="h-4 w-4 shrink-0 text-slate-500 group-hover:text-amber-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z"/>
            </svg>
            {{ __('Platform health') }}
        </a>
        <a href="{{ route('admin.executor-settings.edit') }}"
           class="group flex items-center gap-3 rounded-lg px-3 py-2.5 lg:py-2 text-sm font-medium transition-colors
                  {{ request()->routeIs('admin.executor-settings.*') ? 'bg-amber-500/10 text-amber-300' : 'text-slate-400 hover:bg-slate-800 hover:text-amber-300' }}">
            <svg class="h-4 w-4 shrink-0 text-slate-500 group-hover:text-amber-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12a7.5 7.5 0 0115 0v1.125c0 1.036.84 1.875 1.875 1.875H22.5m-18 0h16.125c1.036 0 1.875.84 1.875 1.875V18a2.25 2.25 0 01-2.25 2.25H6.75A2.25 2.25 0 014.5 18v-2.25m0-3.75V12" />
            </svg>
            {{ __('Executor settings') }}
        </a>
        @if(\Illuminate\Support\Facades\Route::has('admin.logs'))
            <a href="{{ route('admin.logs') }}"
               class="group flex items-center gap-3 rounded-lg px-3 py-2.5 lg:py-2 text-sm font-medium transition-colors
                      {{ request()->routeIs('admin.logs') ? 'bg-amber-500/10 text-amber-300' : 'text-slate-400 hover:bg-slate-800 hover:text-amber-300' }}">
                <svg class="h-4 w-4 shrink-0 text-slate-500 group-hover:text-amber-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17h6m-6-4h6m-7.5 8h9A2.25 2.25 0 0019.5 18.75V7.5L14.25 2.25H7.5A2.25 2.25 0 005.25 4.5v14.25A2.25 2.25 0 007.5 21z" />
                </svg>
                {{ __('Logs') }}
            </a>
        @endif
        @endif

        <div class="px-3 py-2">@include('partials.locale-switcher')</div>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit"
                    class="group w-full flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-slate-400 hover:bg-slate-800 hover:text-red-400 transition-colors text-left">
                <svg class="h-4 w-4 shrink-0 text-slate-500 group-hover:text-red-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75" />
                </svg>
                {{ __('Sign out') }}
            </button>
        </form>
    </div>
</aside>
