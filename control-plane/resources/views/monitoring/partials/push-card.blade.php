{{-- Push notifications on this device. State is driven by resources/js/push.js. --}}
<section id="push" data-push-card @include('partials.push-urls')
         class="scroll-mt-20 rounded-xl border border-slate-800 bg-slate-900/50 p-4 sm:p-5 space-y-4">
    <div class="flex items-start gap-3">
        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-sky-500/15 text-sky-300">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 1.5H8.25A2.25 2.25 0 006 3.75v16.5a2.25 2.25 0 002.25 2.25h7.5A2.25 2.25 0 0018 20.25V3.75a2.25 2.25 0 00-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 18.75h3"/></svg>
        </span>
        <div class="min-w-0">
            <h2 class="text-sm font-semibold text-slate-100">{{ __('Push notifications') }}</h2>
            <p class="mt-0.5 text-xs text-slate-400">
                {{ __('Critical alerts on your phone or laptop the moment they go to Slack. Works when the tab is closed. Free, and nothing to install.') }}
            </p>
        </div>
    </div>

    {{-- This device --}}
    <div class="rounded-lg border border-slate-800 bg-slate-950/40 p-3 sm:p-4">
        <div data-push-state="loading">
            <p class="text-xs text-slate-500">{{ __('Checking this device…') }}</p>
        </div>

        <div data-push-state="ask" class="hidden">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-sm font-medium text-slate-200">{{ __('This device is not getting alerts yet') }}</p>
                <p class="mt-0.5 text-xs text-slate-500">{{ __('Your browser will ask for permission. You can turn it off any time.') }}</p>
            </div>
            <button type="button" data-push-enable class="btn-primary w-full sm:w-auto">{{ __('Turn on alerts on this device') }}</button>
        </div>
        </div>

        <div data-push-state="on" class="hidden">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-2">
                <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-emerald-400 shadow-[0_0_0_3px_rgba(52,211,153,0.2)]"></span>
                <div>
                    <p class="text-sm font-medium text-emerald-200">{{ __('This device gets alerts') }}</p>
                    <p class="mt-0.5 text-xs text-slate-500">{{ __('Send a test to see what an alert looks like.') }}</p>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-2 sm:flex">
                <button type="button" data-push-test class="btn-secondary-sm py-2">{{ __('Send test') }}</button>
                <button type="button" data-push-disable class="btn-ghost text-xs py-2 hover:text-red-300">{{ __('Turn off here') }}</button>
            </div>
        </div>
        </div>

        <div data-push-state="ios-install" class="hidden space-y-2">
            <p class="text-sm font-medium text-slate-200">{{ __('One extra step on iPhone and iPad') }}</p>
            <ol class="list-decimal space-y-1 pl-5 text-xs text-slate-400">
                <li>{{ __('Tap the Share button in Safari.') }}</li>
                <li>{{ __('Choose “Add to Home Screen”.') }}</li>
                <li>{{ __('Open sshship from the new home-screen icon and come back to this page.') }}</li>
            </ol>
            <p class="text-[11px] text-slate-500">{{ __('Apple only allows web notifications for apps on the home screen (iOS 16.4 or newer).') }}</p>
        </div>

        <div data-push-state="blocked" class="hidden space-y-1">
            <p class="text-sm font-medium text-amber-200">{{ __('Notifications are blocked for this site') }}</p>
            <p class="text-xs text-slate-400">{{ __('Click the lock icon next to the address bar, allow Notifications, then reload this page.') }}</p>
        </div>

        <div data-push-state="unsupported" class="hidden">
            <p class="text-xs text-slate-400">{{ __('This browser does not support push notifications. Try Chrome, Edge, Firefox or Safari.') }}</p>
        </div>

        <div data-push-state="insecure" class="hidden">
            <p class="text-xs text-slate-400">{{ __('Push notifications need HTTPS. Open the dashboard over https:// to turn them on.') }}</p>
        </div>

        <div data-push-state="off" class="hidden">
            <p class="text-xs text-slate-400">{{ __('Push notifications are turned off on this sshship server.') }}</p>
        </div>
    </div>

    {{-- What to send --}}
    <div data-push-prefs class="space-y-2 transition-opacity">
        <p class="text-[11px] font-medium uppercase tracking-wide text-slate-500">{{ __('What should buzz your phone?') }}</p>
        <div class="grid gap-2 sm:grid-cols-2">
            <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2.5 has-[:checked]:border-sky-500/40 has-[:checked]:bg-sky-500/5">
                <input type="radio" name="push_min_severity" value="critical" class="mt-0.5 h-4 w-4 border-slate-600 bg-slate-950 text-sky-500">
                <span>
                    <span class="block text-xs font-medium text-slate-200">{{ __('Critical only') }}</span>
                    <span class="block text-[11px] text-slate-500 mt-0.5">{{ __('Server down, site offline, disk almost full. Recommended.') }}</span>
                </span>
            </label>
            <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2.5 has-[:checked]:border-sky-500/40 has-[:checked]:bg-sky-500/5">
                <input type="radio" name="push_min_severity" value="warning" class="mt-0.5 h-4 w-4 border-slate-600 bg-slate-950 text-sky-500">
                <span>
                    <span class="block text-xs font-medium text-slate-200">{{ __('Critical + warnings') }}</span>
                    <span class="block text-[11px] text-slate-500 mt-0.5">{{ __('Also high CPU, memory and log warnings.') }}</span>
                </span>
            </label>
        </div>
        <label class="flex cursor-pointer items-center gap-2.5 px-1 py-1">
            <input type="checkbox" name="push_recoveries" value="1" class="h-4 w-4 rounded border-slate-600 bg-slate-950 text-sky-500">
            <span class="text-xs text-slate-300">{{ __('Tell me when it’s fixed') }}</span>
        </label>
        <p class="text-[11px] text-slate-500">{{ __('Teammates on a server’s team get its alerts too once they turn on push in their own browser.') }}</p>
    </div>

    {{-- Devices --}}
    <div class="space-y-1">
        <p class="text-[11px] font-medium uppercase tracking-wide text-slate-500">{{ __('Your devices') }}</p>
        <ul data-push-devices class="divide-y divide-slate-800/70"></ul>
        <p data-push-devices-empty class="text-xs text-slate-500">{{ __('No devices yet.') }}</p>
    </div>
</section>
