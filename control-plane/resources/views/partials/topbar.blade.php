<header class="relative flex h-14 flex-shrink-0 items-center justify-between border-b border-slate-800/80 bg-slate-900/40 px-4 lg:px-8 backdrop-blur-sm">
    <div class="pointer-events-none absolute inset-0 blue-sprinkle opacity-50" aria-hidden="true"></div>
    {{-- Breadcrumb / page name --}}
    <div class="relative flex items-center gap-2 text-sm text-slate-400">
        @yield('breadcrumb')
        @if (!View::hasSection('breadcrumb'))
            <span class="capitalize">{{ str_replace(['.', '-', '_'], [' · ', ' ', ' '], request()->route()->getName() ?? 'Dashboard') }}</span>
        @endif
    </div>

    {{-- Right actions --}}
    <div class="relative flex items-center gap-3">
        @yield('topbar-actions')

        <button type="button"
                data-theme-toggle
                class="relative inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-800 hover:text-slate-200 transition-colors"
                title="Toggle light / dark / system"
                aria-label="Toggle theme">
            <svg class="theme-icon-sun h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z"/>
            </svg>
            <svg class="theme-icon-moon absolute h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.72 9.72 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z"/>
            </svg>
        </button>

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
                 class="hidden absolute right-0 top-full mt-2 w-80 rounded-xl border border-slate-800 bg-slate-900 shadow-2xl z-50 overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-800 px-4 py-3">
                    <span class="text-xs font-semibold text-slate-300">Notifications</span>
                    <button type="button" data-notif-mark-all class="text-[11px] text-emerald-400 hover:text-emerald-300 transition-colors">Mark all read</button>
                </div>
                <ul id="notif-list" class="max-h-80 overflow-y-auto divide-y divide-slate-800/60">
                    <li class="px-4 py-6 text-center text-xs text-slate-500">No notifications yet.</li>
                </ul>
            </div>
        </div>

        {{-- User + logout --}}
        <div class="flex items-center gap-2 pl-3 border-l border-slate-800">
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
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"
                        class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs text-slate-400 hover:bg-slate-800 hover:text-red-400 transition-colors">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75" />
                    </svg>
                    Logout
                </button>
            </form>
        </div>
    </div>
</header>
