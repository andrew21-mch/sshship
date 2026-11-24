{{-- EN / FR switch. Saves to the account when signed in, and to a cookie either way. --}}
@php
    $current = app()->getLocale();
@endphp
<nav class="inline-flex items-center gap-1 text-xs {{ $class ?? 'text-slate-500' }}" aria-label="{{ __('Language') }}">
    @foreach (['en' => 'EN', 'fr' => 'FR'] as $code => $label)
        @if ($code === $current)
            <span class="font-semibold text-slate-200" aria-current="true">{{ $label }}</span>
        @else
            <a href="{{ route('locale.switch', $code) }}" class="hover:text-slate-200 transition-colors" hreflang="{{ $code }}" lang="{{ $code }}">{{ $label }}</a>
        @endif
        @if (! $loop->last)<span class="text-slate-700">/</span>@endif
    @endforeach
</nav>
