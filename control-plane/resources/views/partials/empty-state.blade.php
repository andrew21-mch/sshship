{{--
  Shared empty state for index pages.
  @param string $title
  @param string|null $description
  @param string $icon  Heroicons outline path d=
  @param string $ctaHref
  @param string $ctaLabel
  @param string|null $secondaryHref
  @param string|null $secondaryLabel
--}}
@php
    $title = $title ?? 'Nothing here yet';
    $description = $description ?? null;
    $icon = $icon ?? 'M12 4.5v15m7.5-7.5h-15';
    $ctaHref = $ctaHref ?? '#';
    $ctaLabel = $ctaLabel ?? 'Get started';
    $secondaryHref = $secondaryHref ?? null;
    $secondaryLabel = $secondaryLabel ?? null;
@endphp
<div class="relative overflow-hidden rounded-xl border border-dashed border-slate-700/80 bg-slate-900/50 py-14 sm:py-16 text-center"
     data-motion-section>
    <div class="pointer-events-none absolute inset-0 blue-sprinkle opacity-70" aria-hidden="true"></div>
    <div class="relative mx-auto max-w-sm px-6" data-motion-reveal>
        <div class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full border border-sky-500/20 bg-sky-500/10">
            <svg class="h-6 w-6 text-sky-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}" />
            </svg>
        </div>
        <p class="text-sm font-medium text-slate-200">{{ $title }}</p>
        @if ($description)
            <p class="mt-2 text-sm text-slate-400 leading-relaxed">{{ $description }}</p>
        @endif
        <div class="mt-5 flex flex-col sm:flex-row items-center justify-center gap-3">
            <a href="{{ $ctaHref }}"
               class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                {{ $ctaLabel }}
            </a>
            @if ($secondaryHref && $secondaryLabel)
                <a href="{{ $secondaryHref }}"
                   class="inline-flex text-xs text-sky-400 hover:text-sky-300 transition-colors">
                    {{ $secondaryLabel }}
                </a>
            @endif
        </div>
    </div>
</div>
