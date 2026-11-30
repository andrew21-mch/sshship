<header class="relative z-30 flex min-h-14 flex-shrink-0 flex-wrap items-center gap-x-3 gap-y-2 border-b border-slate-800/80 bg-slate-900/40 px-3 py-2 pt-[max(0.5rem,env(safe-area-inset-top))] sm:px-4 lg:h-14 lg:flex-nowrap lg:px-8 lg:py-0 backdrop-blur-sm">
    <div class="pointer-events-none absolute inset-0 blue-sprinkle opacity-50" aria-hidden="true"></div>
    {{-- Menu (mobile) + breadcrumb / page name --}}
    <div class="relative order-1 flex min-w-0 flex-1 items-center gap-2 text-sm text-slate-400">
        <button type="button" data-mobile-nav-open aria-controls="app-sidebar" aria-expanded="false"
                class="lg:hidden -ml-1 shrink-0 rounded-lg p-2 text-slate-300 hover:bg-slate-800 hover:text-slate-100"
                aria-label="{{ __('Open menu') }}">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/></svg>
        </button>
        <a href="{{ route('dashboard') }}" class="lg:hidden shrink-0" aria-label="sshship">
            <img src="{{ asset('brand/sshship-mark.svg') }}" alt="" class="h-6 w-6">
        </a>
        <div class="app-crumbs flex min-w-0 items-center gap-1 truncate [&>*]:truncate">
            @yield('breadcrumb')
            @if (!View::hasSection('breadcrumb'))
                <span class="capitalize">{{ str_replace(['.', '-', '_'], [' · ', ' ', ' '], request()->route()->getName() ?? 'Dashboard') }}</span>
            @endif
        </div>
    </div>

    {{-- Page actions: own scrollable row on phones, inline from sm up --}}
    @hasSection('topbar-actions')
        <div class="relative order-3 -mx-3 flex basis-[calc(100%+1.5rem)] items-center gap-2 overflow-x-auto px-3 pb-1 [scrollbar-width:none] sm:order-2 sm:mx-0 sm:basis-auto sm:overflow-visible sm:px-0 sm:pb-0 [&>*]:shrink-0">
            @yield('topbar-actions')
        </div>
    @endif

    {{-- Right actions --}}
    <div class="relative order-2 flex shrink-0 items-center gap-1.5 sm:order-3 sm:gap-3">
        @include('partials.theme-toggle')

        {{-- Notification bell --}}
        <div class="relative"
             id="notif-wrapper"
             data-notif-feed-url="{{ route('notifications.feed') }}"
             data-notif-read-url="{{ url('/notifications') }}"
             data-notif-read-all-url="{{ route('notifications.readAll') }}">
            <button id="notif-btn"
                    type="button"
                    data-notif-toggle
                    class="relative rounded-lg p-1.5 text-slate-400 hover:bg-slate-800 hover:text-slate-200 transition-colors">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/>
                </svg>
                <span id="notif-badge"
                      class="absolute -top-0.5 -right-0.5 hidden h-4 min-w-[1rem] items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold text-white leading-none">
                    0
                </span>
            </button>

            {{-- Dropdown panel --}}
            <div id="notif-panel"
                 class="hidden absolute right-0 top-full mt-2 w-[min(20rem,calc(100vw-1.5rem))] rounded-xl border border-slate-800 bg-slate-900 shadow-2xl z-50 overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-800 px-4 py-3">
                    <span class="text-xs font-semibold text-slate-300">{{ __('Notifications') }}</span>
                    <button type="button" data-notif-mark-all class="text-[11px] text-emerald-400 hover:text-emerald-300 transition-colors">{{ __('Mark all read') }}</button>
                </div>
                <ul id="notif-list" class="max-h-80 overflow-y-auto divide-y divide-slate-800/60">
                    <li class="px-4 py-6 text-center text-xs text-slate-500">{{ __('No notifications yet.') }}</li>
                </ul>
            </div>
        </div>

        {{-- User + logout --}}
        <div class="flex items-center gap-2 sm:pl-3 sm:border-l border-slate-800">
            @php
                // Effective plan follows PlanLimits (team subscription when current_team_id is set).
                $userPlan = isset($limits) ? $limits->plan() : (auth()->user()->plan ?? 'free');
                $planColors = ['free' => 'text-slate-400 border-slate-700', 'starter' => 'text-blue-300 border-blue-700', 'pro' => 'text-emerald-300 border-emerald-700', 'business' => 'text-purple-300 border-purple-700'];
                $planColor  = $planColors[$userPlan] ?? $planColors['free'];
            @endphp
            <span class="hidden sm:block text-sm text-slate-300">{{ auth()->user()->name }}</span>
            <a href="{{ route('pricing') }}" class="hidden sm:inline-flex items-center rounded border {{ $planColor }} px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider hover:opacity-80 transition-opacity">
                {{ ucfirst($userPlan) }}
            </a>
            <form method="POST" action="{{ route('logout') }}" class="hidden sm:block">
                @csrf
                <button type="submit"
                        class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs text-slate-400 hover:bg-slate-800 hover:text-red-400 transition-colors">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75" />
                    </svg>
                    {{ __('Logout') }}
                </button>
            </form>
        </div>
    </div>
</header>
