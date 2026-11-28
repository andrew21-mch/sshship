{{-- Shown by resources/js/push.js only when this device can get push and isn't subscribed yet. --}}
<div data-push-banner @include('partials.push-urls')
     class="hidden mb-5 rounded-xl border border-sky-500/25 bg-gradient-to-r from-sky-500/10 via-slate-900/60 to-emerald-500/10 p-4">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="flex min-w-0 flex-1 items-start gap-3">
            <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-sky-500/15 text-sky-300">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/></svg>
            </span>
            <div class="min-w-0">
                <p class="text-sm font-semibold text-slate-100">{{ __('Know the moment a server needs you') }}</p>
                <p data-push-banner-ask class="mt-0.5 text-xs text-slate-400">
                    {{ __('Get critical alerts as notifications on this device. The same alerts your team sees in Slack, even when this tab is closed.') }}
                </p>
                <p data-push-banner-ios class="hidden mt-0.5 text-xs text-slate-400">
                    {{ __('On iPhone: tap') }}
                    <svg class="inline h-3.5 w-3.5 -mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 8.25H7.5a2.25 2.25 0 00-2.25 2.25v9a2.25 2.25 0 002.25 2.25h9a2.25 2.25 0 002.25-2.25v-9a2.25 2.25 0 00-2.25-2.25H15m0-3l-3-3m0 0l-3 3m3-3V15"/></svg>
                    {{ __('Share → “Add to Home Screen”, open sshship from your home screen, then turn on alerts.') }}
                </p>
            </div>
        </div>
        <div class="flex shrink-0 items-center gap-2">
            <button type="button" data-push-banner-dismiss class="btn-ghost text-xs">{{ __('Not now') }}</button>
            <button type="button" data-push-enable data-push-banner-ask class="btn-primary-sm py-2">{{ __('Turn on alerts') }}</button>
        </div>
    </div>
</div>
