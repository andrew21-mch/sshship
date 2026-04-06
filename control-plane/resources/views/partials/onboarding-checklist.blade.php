@php
    $onboardingDone = $onboardingHasServer && $onboardingHasProject && $onboardingHasDeployOk;
@endphp
@if (! $onboardingDone)
    <div class="rounded-xl border border-sky-500/25 bg-sky-500/5 p-4 sm:p-5">
        <div class="flex items-start gap-3">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-sky-500/15 text-sky-400">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </span>
            <div class="min-w-0 flex-1">
                <h2 class="text-sm font-semibold text-sky-200">Getting started</h2>
                <p class="mt-1 text-xs text-slate-500 leading-relaxed">Complete these steps once — then this card hides automatically.</p>
                <ol class="mt-3 space-y-2 text-sm">
                    <li class="flex items-center gap-2">
                        @if ($onboardingHasServer)
                            <span class="text-emerald-400" aria-hidden="true">✓</span>
                            <span class="text-slate-500 line-through">Add a server</span>
                        @else
                            <span class="text-slate-600">1.</span>
                            <a href="{{ route('servers.create') }}" class="text-sky-400 hover:text-sky-300">Add a server</a>
                            <span class="text-xs text-slate-600">— paste SSH key, test connection</span>
                        @endif
                    </li>
                    <li class="flex items-center gap-2">
                        @if ($onboardingHasProject)
                            <span class="text-emerald-400" aria-hidden="true">✓</span>
                            <span class="text-slate-500 line-through">Create a project</span>
                        @else
                            <span class="text-slate-600">2.</span>
                            <a href="{{ route('projects.create') }}" class="text-sky-400 hover:text-sky-300">Create a project</a>
                            <span class="text-xs text-slate-600">— Git, upload, or Docker Compose</span>
                        @endif
                    </li>
                    <li class="flex items-center gap-2">
                        @if ($onboardingHasDeployOk)
                            <span class="text-emerald-400" aria-hidden="true">✓</span>
                            <span class="text-slate-500 line-through">Run a successful deploy</span>
                        @else
                            <span class="text-slate-600">3.</span>
                            @if ($onboardingHasProject)
                                <a href="{{ route('projects.index') }}" class="text-sky-400 hover:text-sky-300">Open a project</a>
                                <span class="text-xs text-slate-600">— Deploy now and wait for success</span>
                            @else
                                <span class="text-slate-500">Run a successful deploy</span>
                                <span class="text-xs text-slate-600">— after you have a project</span>
                            @endif
                        @endif
                    </li>
                </ol>
                <p class="mt-3 text-[11px] text-slate-600">
                    Questions? See the <a href="{{ route('docs') }}" class="text-slate-400 hover:text-slate-300 underline">docs</a> or contact support.
                </p>
            </div>
        </div>
    </div>
@endif
