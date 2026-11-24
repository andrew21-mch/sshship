@php
    $onboardingDone = $onboardingHasServer && $onboardingHasProject && $onboardingHasDeployOk;
@endphp
@if (! $onboardingDone)
    <div class="panel border-sky-500/25 bg-sky-500/5 p-4 sm:p-5">
        <div class="flex items-start gap-3">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-sky-500/15 text-sky-400">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </span>
            <div class="min-w-0 flex-1">
                <h2 class="text-sm font-semibold text-sky-100">{{ __('Getting started') }}</h2>
                <p class="mt-1 text-xs text-slate-500 leading-relaxed">{{ __('Three steps to your first deploy. This card hides when you’re done.') }}</p>
                <ol class="mt-3 space-y-2.5 text-sm">
                    <li class="flex items-start gap-2">
                        @if ($onboardingHasServer)
                            <span class="text-emerald-400 mt-0.5" aria-hidden="true">✓</span>
                            <span class="text-slate-500 line-through">{{ __('Add a server') }}</span>
                        @else
                            <span class="text-slate-600 mt-0.5">1.</span>
                            <div>
                                <a href="{{ route('servers.create') }}" class="text-sky-400 hover:text-sky-300 font-medium">{{ __('Add a server') }}</a>
                                <p class="text-xs text-slate-600 mt-0.5">{{ __('Connect a VPS with an SSH key, then Test SSH.') }}</p>
                            </div>
                        @endif
                    </li>
                    <li class="flex items-start gap-2">
                        @if ($onboardingHasProject)
                            <span class="text-emerald-400 mt-0.5" aria-hidden="true">✓</span>
                            <span class="text-slate-500 line-through">{{ __('Create a project') }}</span>
                        @else
                            <span class="text-slate-600 mt-0.5">2.</span>
                            <div>
                                @if ($onboardingHasServer)
                                    <a href="{{ route('projects.create') }}" class="text-sky-400 hover:text-sky-300 font-medium">{{ __('Create a project') }}</a>
                                @else
                                    <span class="text-slate-500">{{ __('Create a project') }}</span>
                                @endif
                                <p class="text-xs text-slate-600 mt-0.5">{{ __('Point at Git or a zip, pick a template, set build steps.') }}</p>
                            </div>
                        @endif
                    </li>
                    <li class="flex items-start gap-2">
                        @if ($onboardingHasDeployOk)
                            <span class="text-emerald-400 mt-0.5" aria-hidden="true">✓</span>
                            <span class="text-slate-500 line-through">{{ __('Run a successful deploy') }}</span>
                        @else
                            <span class="text-slate-600 mt-0.5">3.</span>
                            <div>
                                @if ($onboardingHasProject)
                                    <a href="{{ route('projects.index') }}" class="text-sky-400 hover:text-sky-300 font-medium">{{ __('Open your project') }}</a>
                                    <p class="text-xs text-slate-600 mt-0.5">{{ __('Click Deploy now and watch the logs until it succeeds.') }}</p>
                                @else
                                    <span class="text-slate-500">{{ __('Run a successful deploy') }}</span>
                                    <p class="text-xs text-slate-600 mt-0.5">{{ __('Available after you create a project.') }}</p>
                                @endif
                            </div>
                        @endif
                    </li>
                </ol>
                <p class="mt-3 text-[11px] text-slate-600">
                    {{ __('Questions?') }}
                    <a href="{{ route('docs') }}" class="text-slate-400 hover:text-slate-300 underline">{{ __('Docs') }}</a>
                    {{ __('or') }}
                    <a href="{{ route('support.index') }}" class="text-slate-400 hover:text-slate-300 underline">{{ __('open a support ticket') }}</a>.
                </p>
            </div>
        </div>
    </div>
@endif
