{{-- Live "Issue SSL" progress: one row per step, server output per step, clear result. --}}
<div id="ssl-modal" class="fixed inset-0 z-[9000] hidden" role="dialog" aria-modal="true" aria-labelledby="ssl-modal-title">
    <div class="absolute inset-0 bg-slate-950/80 backdrop-blur-sm" data-ssl-close></div>
    <div class="relative mx-auto mt-[6vh] flex max-h-[88vh] w-[calc(100%-2rem)] max-w-2xl flex-col overflow-hidden rounded-2xl border border-slate-700 bg-slate-900 shadow-2xl">
        <header class="flex items-start justify-between gap-3 border-b border-slate-800 px-5 py-4">
            <div class="min-w-0">
                <h2 id="ssl-modal-title" class="text-sm font-semibold text-slate-100">{{ __('Issue SSL') }}</h2>
                <p class="truncate font-mono text-xs text-slate-400" data-ssl-host></p>
            </div>
            <button type="button" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-800 hover:text-slate-100" data-ssl-close aria-label="{{ __('Close') }}">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </header>

        <div class="overflow-y-auto px-5 py-4 space-y-4">
            {{-- Overall state --}}
            <div data-ssl-banner class="hidden rounded-lg border px-3 py-2.5 text-sm"></div>

            {{-- Sudo needs a password: ask for it right here --}}
            <div data-ssl-sudo class="hidden rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 space-y-2">
                <p class="text-xs text-amber-100" data-ssl-sudo-text></p>
                <form class="flex flex-wrap gap-2" onsubmit="return false">
                    <input type="password" autocomplete="off" data-ssl-sudo-input
                           placeholder="{{ __('Sudo password') }}"
                           class="min-w-0 flex-1 rounded-lg border border-slate-700 bg-slate-950 px-3 py-1.5 text-xs text-slate-200 outline-none focus:border-sky-500">
                    <button type="submit" data-ssl-sudo-save class="rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400 disabled:opacity-50">{{ __('Save & retry') }}</button>
                </form>
                <p class="text-[11px] text-slate-400" data-ssl-sudo-msg>{{ __('Tested on the server first, then stored encrypted. Used only to run sudo for SSL and NGINX tasks.') }}</p>
            </div>

            {{-- Steps --}}
            <ol class="space-y-2" data-ssl-steps></ol>

            <p class="text-[11px] text-slate-500" data-ssl-hint></p>
        </div>

        <footer class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-800 px-5 py-3">
            <span class="mr-auto text-[11px] text-slate-500" data-ssl-bg-note>{{ __('You can close this window — it keeps running on the server.') }}</span>
            <a href="#" target="_blank" rel="noopener" class="hidden rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400" data-ssl-open>{{ __('Open site') }}</a>
            <button type="button" class="hidden rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400" data-ssl-retry>{{ __('Retry') }}</button>
            <button type="button" class="rounded-lg border border-slate-700 px-3 py-1.5 text-xs text-slate-300 hover:border-slate-500" data-ssl-close>{{ __('Close') }}</button>
        </footer>
    </div>
</div>
