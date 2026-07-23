{{-- Shared marketing hero atmosphere + photo backdrop --}}
@php
    $heroIntensity = $heroIntensity ?? 'default';
@endphp
<div class="absolute inset-0 overflow-hidden" aria-hidden="true">
    <div class="absolute inset-0 hero-atmosphere"></div>
    <div class="absolute inset-0 hero-photo {{ $heroIntensity === 'soft' ? 'hero-photo--soft' : '' }}"
         style="background-image: url('{{ asset('marketing/hero-bg.png') }}')"></div>
    <div class="absolute inset-0 grid-bg hero-grid-fade opacity-70"></div>
    <div class="absolute inset-0 hero-noise"></div>
    <div class="pointer-events-none absolute -top-28 left-1/2 -translate-x-1/2 h-[420px] w-[680px] sm:h-[520px] sm:w-[900px] rounded-full bg-emerald-400/14 blur-3xl"
         data-motion-orb></div>
    <div class="pointer-events-none absolute top-[26%] -right-24 h-72 w-72 rounded-full bg-sky-500/16 blur-3xl hidden sm:block"
         data-motion-orb></div>
    <div class="pointer-events-none absolute bottom-[-8%] left-[6%] h-56 w-56 rounded-full bg-blue-500/12 blur-3xl hidden lg:block"
         data-motion-orb></div>
</div>
