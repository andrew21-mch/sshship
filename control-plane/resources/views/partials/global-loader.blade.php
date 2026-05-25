<div id="global-loader"
     class="hidden fixed inset-0 z-[9999] bg-slate-950/70 backdrop-blur-[2px]">
    <div class="h-full w-full flex items-center justify-center p-6">
        <div class="flex flex-col items-center gap-4">
            <div class="relative h-14 w-14">
                <svg class="absolute inset-0 h-14 w-14 animate-spin text-emerald-400/80"
                     viewBox="0 0 24 24" fill="none">
                    <circle class="opacity-20" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" />
                    <path d="M22 12a10 10 0 0 1-10 10"
                          stroke="currentColor"
                          stroke-linecap="round"
                          stroke-width="3" />
                </svg>
                <div class="absolute inset-0 flex items-center justify-center">
                    <img src="{{ asset('brand/sshship-mark.svg') }}" alt="sshship" class="h-7 w-7">
                </div>
            </div>
            <p class="text-xs text-slate-300 font-medium">Loading…</p>
        </div>
    </div>
</div>

